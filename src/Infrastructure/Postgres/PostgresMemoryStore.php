<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\ChangeLog\Action;
use App\Domain\ChangeLog\Announcement;
use App\Domain\ChangeLog\Announcements;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\ChangeLog\MemoryNow;
use App\Domain\ChangeLog\RecordedAction;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\RowKey;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\Alias;
use App\Domain\Memory\Id;
use App\Domain\Memory\Json;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Link;
use App\Domain\Memory\LinkType;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Mind;
use App\Domain\Memory\Moment;
use App\Domain\Memory\Note;
use App\Domain\Memory\Reference;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;
use JsonException;
use PDO;
use Psr\Clock\ClockInterface;
use RuntimeException;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;
use Throwable;
use Tkotosz\CloudEventsOutbox\EventRecorder;

/**
 * The memory store in PostgreSQL (migrations/003-memory-store.sql, the change log in
 * 002-change-log.sql). Rows are written column by column from PostgresRows' lists and read back
 * through it, in the shape the change log keeps (moments in UTC, JSON keys sorted, shapes as
 * GeoJSON). Recording an action is one transaction: the action's id set for it (the database
 * refuses changes outside an action), each row locked and compared with what the change expects,
 * then the rows written and the changes logged, and what they announce (`Announcements`) recorded
 * in the outbox, all in that transaction.
 */
final readonly class PostgresMemoryStore implements MemoryStore
{
    /** The memories a reindex reads at a time. */
    private const int REINDEX_PAGE = 500;

    public function __construct(
        private PDO $pdo,
        private PostgresRows $rows,
        private ClockInterface $clock,
        private EventRecorder $events,
    ) {
    }

    public function nextId(): Id
    {
        $id = Id::from(Uuid7::at($this->clock->now()));

        return $id instanceof Id ? $id : throw new RuntimeException('Cannot make an id.');
    }

    public function memory(MemoryRef $ref): ?Memory
    {
        $row = $this->row(Table::Memories, $ref->mind, $ref->id);

        return $row === null ? null : PostgresRows::made(Memory::fromRow($row));
    }

    public function startingBetween(Mind $mind, Kind $kind, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $rows = $this->rows->read(
            Table::Memories,
            'mind = ? AND kind = ? AND deleted_at IS NULL AND happened_from BETWEEN ?::timestamptz AND ?::timestamptz'
            . ' ORDER BY happened_from, id',
            [$mind->value, $kind->value, Moment::write($from), Moment::write($to)],
        );

        return array_map(static fn (array $row): Memory => PostgresRows::made(Memory::fromRow($row)), $rows);
    }

    public function note(Mind $mind, Id $id): ?Note
    {
        $row = $this->row(Table::Notes, $mind, $id);

        return $row === null ? null : PostgresRows::made(Note::fromRow($row));
    }

    public function notesOf(MemoryRef $memory): array
    {
        $rows = $this->rows->read(Table::Notes, 'mind = ? AND memory_id = ?::uuid ORDER BY written_at, id', [
            $memory->mind->value,
            $memory->id->asString(),
        ]);

        return array_map(static fn (array $row): Note => PostgresRows::made(Note::fromRow($row)), $rows);
    }

    public function reference(Mind $mind, Id $id): ?Reference
    {
        $row = $this->row(Table::References, $mind, $id);

        return $row === null ? null : PostgresRows::made(Reference::fromRow($row));
    }

    public function referenceAt(string $address, array $minds): ?Reference
    {
        $named = PostgresRows::mindNames($minds);
        $rows = $this->rows->read(
            Table::References,
            "address = ? AND mind = ANY (string_to_array(?, ','))"
            . " ORDER BY array_position(string_to_array(?, ','), mind) LIMIT 1",
            [$address, $named, $named],
        );

        return $rows === [] ? null : PostgresRows::made(Reference::fromRow($rows[0]));
    }

    public function referenceIn(Mind $mind, string $address): ?Reference
    {
        $rows = $this->rows->read(Table::References, 'mind = ? AND address = ?', [$mind->value, $address]);

        return $rows === [] ? null : PostgresRows::made(Reference::fromRow($rows[0]));
    }

    public function referencesOf(MemoryRef $memory): array
    {
        $rows = $this->rows->read(Table::References, 'mind = ? AND memory_id = ?::uuid ORDER BY added_at, id', [
            $memory->mind->value,
            $memory->id->asString(),
        ]);

        return array_map(static fn (array $row): Reference => PostgresRows::made(Reference::fromRow($row)), $rows);
    }

    public function alias(Mind $mind, Id $id): ?Alias
    {
        $row = $this->row(Table::Aliases, $mind, $id);

        return $row === null ? null : PostgresRows::made(Alias::fromRow($row));
    }

    public function aliasesOf(MemoryRef $memory): array
    {
        $rows = $this->rows->read(Table::Aliases, 'mind = ? AND memory_id = ?::uuid ORDER BY alias', [
            $memory->mind->value,
            $memory->id->asString(),
        ]);

        return array_map(static fn (array $row): Alias => PostgresRows::made(Alias::fromRow($row)), $rows);
    }

    public function link(Mind $mind, Id $id): ?Link
    {
        $row = $this->row(Table::Links, $mind, $id);

        return $row === null ? null : PostgresRows::made(Link::fromRow($row));
    }

    public function linkBetween(MemoryRef $from, MemoryRef $to, LinkType $type): ?Link
    {
        $rows = $this->rows->read(
            Table::Links,
            'mind = ? AND from_id = ?::uuid AND to_mind = ? AND to_id = ?::uuid AND type = ?',
            [$from->mind->value, $from->id->asString(), $to->mind->value, $to->id->asString(), $type->value],
        );

        return $rows === [] ? null : PostgresRows::made(Link::fromRow($rows[0]));
    }

    public function linksFrom(MemoryRef $from, LinkType $type): array
    {
        $rows = $this->rows->read(
            Table::Links,
            'mind = ? AND from_id = ?::uuid AND type = ? ORDER BY memory_links.made_at, memory_links.id',
            [$from->mind->value, $from->id->asString(), $type->value],
        );

        return array_map(static fn (array $row): Link => PostgresRows::made(Link::fromRow($row)), $rows);
    }

    public function record(Action $action, array $changes): ?ChangedMeanwhile
    {
        try {
            return $this->transaction(fn (): ?ChangedMeanwhile => $this->recordIn($action, $changes));
        } catch (Throwable $e) {
            throw new RuntimeException(
                "The action \"{$action->reason}\" could not be recorded: {$e->getMessage()}",
                previous: $e,
            );
        }
    }

    /**
     * Rows checked, written and logged, and what they announce recorded, in the open transaction.
     *
     * @param non-empty-list<RowChange> $changes
     */
    private function recordIn(Action $action, array $changes): ?ChangedMeanwhile
    {
        $this->pdo->prepare("SELECT set_config('brain.action_id', ?, true)")->execute([$action->id->asString()]);
        $changed = [];
        foreach ($changes as $change) {
            $current = $this->row($change->key->table, $change->key->mind, $change->key->id, forUpdate: true);
            if (!$change->expects($current)) {
                $changed[] = $change->key;
            }
        }
        if ($changed !== []) {
            return new ChangedMeanwhile($changed);
        }
        $this->pdo->prepare(
            'INSERT INTO actions (id, actor, reason, context, at, undoes) VALUES (?::uuid, ?, ?, ?, ?, ?::uuid)',
        )->execute([
            $action->id->asString(),
            $action->actor->value,
            $action->reason,
            $action->context,
            Moment::write($action->at),
            $action->undoes?->asString(),
        ]);
        foreach ($changes as $position => $change) {
            $this->write($change);
            $this->log($action->id, $position, $change);
        }
        $this->announce($action, $changes);

        return null;
    }

    public function resendSearchDocuments(string $reindexId): int
    {
        try {
            return $this->transaction(fn (): int => $this->resendIn($reindexId));
        } catch (Throwable $e) {
            throw new RuntimeException("The search documents could not be announced: {$e->getMessage()}", previous: $e);
        }
    }

    /** Every owner memory not deleted announced, a page at a time, then the reindex completed, in the open transaction. */
    private function resendIn(string $reindexId): int
    {
        $count = 0;
        $after = '00000000-0000-0000-0000-000000000000';
        do {
            $rows = $this->rows->read(
                Table::Memories,
                'mind = ? AND deleted_at IS NULL AND id > ?::uuid ORDER BY id LIMIT ' . self::REINDEX_PAGE,
                [Mind::Owner->value, $after],
            );
            foreach ($rows as $row) {
                $memory = PostgresRows::made(Memory::fromRow($row));
                $this->announced(Announcements::searchDocumentUpdated(
                    $memory,
                    $this->notesOf($memory->ref),
                    $this->aliasesOf($memory->ref),
                    $this->referencesOf($memory->ref),
                ));
                $after = $memory->ref->id->asString();
                ++$count;
            }
        } while (count($rows) === self::REINDEX_PAGE);
        $this->announced(Announcements::reindexCompleted($reindexId, $count));

        return $count;
    }

    /**
     * @template T
     * @param callable(): T $work
     * @return T
     * @throws Throwable what the work throws, after its own transaction is rolled back
     */
    private function transaction(callable $work): mixed
    {
        return Transaction::run($this->pdo, $work);
    }

    public function recorded(Id $action): ?RecordedAction
    {
        $actions = $this->actions('a.id = ?::uuid', [$action->asString()]);
        if ($actions === []) {
            return null;
        }
        $statement = $this->pdo->prepare(
            'SELECT row_table, mind, row_id, before, after FROM changes WHERE action_id = ?::uuid ORDER BY position',
        );
        $statement->execute([$action->asString()]);
        $changes = [];
        foreach (PostgresRows::fetched($statement) as $change) {
            $changes[] = RowChange::recorded(
                self::key(self::text($change, 'row_table'), self::text($change, 'mind'), self::text($change, 'row_id')),
                self::rowFromJson($change['before'] ?? null),
                self::rowFromJson($change['after'] ?? null),
            );
        }
        $undoneBy = $this->pdo->prepare('SELECT id FROM actions WHERE undoes = ?::uuid');
        $undoneBy->execute([$action->asString()]);
        $undo = $undoneBy->fetchColumn();

        return new RecordedAction($actions[0], $changes, is_string($undo) ? self::id($undo) : null);
    }

    public function laterActionsChanging(Id $after, array $rows): array
    {
        if ($rows === []) {
            return [];
        }
        $keys = implode(', ', array_map(static fn (RowKey $row): string => '(?, ?, ?::uuid)', $rows));
        $parameters = [$after->asString()];
        foreach ($rows as $row) {
            array_push($parameters, $row->table->value, $row->mind->value, $row->id->asString());
        }

        return $this->actions(
            "a.seq > (SELECT seq FROM actions WHERE id = ?::uuid) AND a.id IN (SELECT c.action_id FROM changes c"
            . " WHERE (c.row_table, c.mind, c.row_id) IN ({$keys}))",
            $parameters,
        );
    }

    public function rowsPointingAt(MemoryRef $memory): array
    {
        $statement = $this->pdo->prepare(<<<'SQL'
            SELECT 'memory_notes' AS row_table, mind, id FROM memory_notes WHERE mind = :mind AND memory_id = :id
            UNION ALL
            SELECT 'memory_references', mind, id FROM memory_references WHERE mind = :mind AND memory_id = :id
            UNION ALL
            SELECT 'memory_aliases', mind, id FROM memory_aliases WHERE mind = :mind AND memory_id = :id
            UNION ALL
            SELECT 'memory_links', mind, id FROM memory_links
                WHERE (mind = :mind AND from_id = :id) OR (to_mind = :mind AND to_id = :id)
            UNION ALL
            SELECT 'memories', mind, id FROM memories
                WHERE (origin_mind = :mind AND origin_id = :id)
                OR (happened_in_mind = :mind AND happened_in_id = :id)
                OR (recorded_in_mind = :mind AND recorded_in_id = :id)
            SQL);
        $statement->execute(['mind' => $memory->mind->value, 'id' => $memory->id->asString()]);

        return array_map(
            static fn (array $row): RowKey => self::key(
                self::text($row, 'row_table'),
                self::text($row, 'mind'),
                self::text($row, 'id'),
            ),
            PostgresRows::fetched($statement),
        );
    }

    /**
     * What the changes announce, recorded in the outbox in the open transaction: the touched
     * memories read as the transaction has left them.
     *
     * @param list<RowChange> $changes
     */
    private function announce(Action $action, array $changes): void
    {
        $now = array_map(
            fn (MemoryRef $ref): MemoryNow => MemoryNow::read($this, $ref),
            Announcements::touched($changes),
        );
        foreach (Announcements::of($action, $changes, $now) as $announcement) {
            $this->announced($announcement);
        }
    }

    private function announced(Announcement $announcement): void
    {
        $this->events->record($announcement->type, $announcement->subject, $announcement->data);
    }

    /** @return array<string, mixed>|null the row, as the change log keeps it */
    private function row(Table $table, Mind $mind, Id $id, bool $forUpdate = false): ?array
    {
        $rows = $this->rows->read($table, 'mind = ? AND id = ?::uuid' . ($forUpdate ? ' FOR UPDATE' : ''), [
            $mind->value,
            $id->asString(),
        ]);

        return $rows[0] ?? null;
    }

    /** The change made to its row: added, changed in place, or removed. */
    private function write(RowChange $change): void
    {
        match (true) {
            $change->after === null => $this->delete($change->key),
            $change->before === null => $this->insert($change->key->table, $change->after),
            default => $this->update($change->key, $change->after),
        };
    }

    private function delete(RowKey $key): void
    {
        $this->pdo->prepare("DELETE FROM {$key->table->value} WHERE mind = ? AND id = ?::uuid")
            ->execute([$key->mind->value, $key->id->asString()]);
    }

    /** @param array<string, mixed> $row */
    private function insert(Table $table, array $row): void
    {
        $columns = PostgresRows::COLUMNS[$table->value];
        $this->pdo->prepare(
            "INSERT INTO {$table->value} (" . implode(', ', array_keys($columns)) . ') VALUES ('
            . implode(', ', array_map(self::placeholder(...), $columns)) . ')',
        )->execute(self::values($columns, $row));
    }

    /** @param array<string, mixed> $row */
    private function update(RowKey $key, array $row): void
    {
        $columns = PostgresRows::COLUMNS[$key->table->value];
        $set = [];
        foreach ($columns as $column => $type) {
            $set[] = "{$column} = " . self::placeholder($type);
        }
        $sql = "UPDATE {$key->table->value} SET " . implode(', ', $set) . ' WHERE mind = ? AND id = ?::uuid';
        $this->pdo->prepare($sql)->execute([...self::values($columns, $row), $key->mind->value, $key->id->asString()]);
    }

    /** Where a value goes in SQL: as it is, but a shape made from its GeoJSON (PostgreSQL casts the rest by its column). */
    private static function placeholder(string $type): string
    {
        return $type === 'shape' ? 'ST_GeomFromGeoJSON(?)::geography' : '?';
    }

    /**
     * The row's values in its columns' order, as text (JSON written out).
     *
     * @param array<string, string> $columns
     * @param array<string, mixed> $row
     * @return list<string|null>
     */
    private static function values(array $columns, array $row): array
    {
        $values = [];
        foreach ($columns as $column => $type) {
            $values[] = self::written($row[$column] ?? null, $type);
        }

        return $values;
    }

    private function log(Id $action, int $position, RowChange $change): void
    {
        $this->pdo->prepare(
            'INSERT INTO changes (action_id, position, row_table, mind, row_id, before, after)'
            . ' VALUES (?::uuid, ?, ?, ?, ?::uuid, ?::jsonb, ?::jsonb)',
        )->execute([
            $action->asString(),
            $position,
            $change->key->table->value,
            $change->key->mind->value,
            $change->key->id->asString(),
            $change->before === null ? null : self::json($change->before),
            $change->after === null ? null : self::json($change->after),
        ]);
    }

    /**
     * The actions matching the condition (on `actions a`), oldest first.
     *
     * @param list<string> $parameters
     * @return list<Action>
     */
    private function actions(string $where, array $parameters): array
    {
        $statement = $this->pdo->prepare(
            'SELECT a.id, a.actor, a.reason, a.context, a.at, a.undoes FROM actions a'
            . " WHERE {$where} ORDER BY a.seq",
        );
        $statement->execute($parameters);
        $actions = [];
        foreach (PostgresRows::fetched($statement) as $row) {
            $undoes = $row['undoes'] ?? null;
            $actions[] = new Action(
                self::id(self::text($row, 'id')),
                Maker::from(self::text($row, 'actor')),
                self::text($row, 'reason'),
                $row['context'] ?? null,
                new SafeDateTimeImmutable(self::text($row, 'at')),
                $undoes === null ? null : self::id($undoes),
            );
        }

        return $actions;
    }

    /** @param array<string, string|null> $row */
    private static function text(array $row, string $column): string
    {
        return $row[$column] ?? throw new RuntimeException("The database gave no {$column}");
    }

    private static function written(mixed $value, string $type): ?string
    {
        if ($value === null) {
            return null;
        }
        if ($type === 'json') {
            return self::json(is_array($value) ? $value : []);
        }
        if ($type === 'boolean') {
            return is_bool($value)
                ? ($value ? 'true' : 'false')
                : throw new RuntimeException('A boolean value that is not true or false');
        }

        return is_string($value) ? $value : throw new RuntimeException("A {$type} value that is not text");
    }

    /** @param array<mixed> $value */
    private static function json(array $value): string
    {
        try {
            return json_encode($value === [] ? (object) [] : $value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        } catch (JsonException $e) {
            throw new RuntimeException('A row that is not JSON', previous: $e);
        }
    }

    /** @return array<string, mixed>|null */
    private static function rowFromJson(?string $json): ?array
    {
        return $json === null ? null : Json::object(PostgresRows::decoded($json));
    }

    private static function key(string $table, string $mind, string $id): RowKey
    {
        $table = Table::tryFrom($table);
        $mind = Mind::tryFrom($mind);

        return $table !== null && $mind !== null
            ? new RowKey($table, $mind, self::id($id))
            : throw new RuntimeException('A change logged for a table or mind that does not exist');
    }

    private static function id(string $id): Id
    {
        $made = Id::from($id);

        return $made instanceof Id ? $made : throw new RuntimeException("An id kept that is not a UUID: {$id}");
    }
}
