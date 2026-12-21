<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\ChangeLog\Action;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\ChangeLog\RecordedAction;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\RowKey;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\Alias;
use App\Domain\Memory\Id;
use App\Domain\Memory\InvalidValue;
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
use App\Domain\Memory\Shape;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;
use JsonException;
use PDO;
use PDOStatement;
use Psr\Clock\ClockInterface;
use RuntimeException;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;
use Throwable;

/**
 * The memory store in PostgreSQL (migrations/003-memory-store.sql, the change log in
 * 002-change-log.sql). Rows are written column by column from the lists below and read back in the
 * shape the change log keeps (moments in UTC, JSON keys sorted, shapes as GeoJSON). Recording an
 * action is one transaction: the action's id set for it (the database refuses changes outside an
 * action), each row locked and compared with what the change expects, then the rows written and
 * the changes logged.
 */
final readonly class PostgresMemoryStore implements MemoryStore
{
    /** Each table's columns and what they hold: text, uuid, moment, json or shape. */
    private const array COLUMNS = [
        'memories' => [
            'mind' => 'text', 'id' => 'uuid', 'kind' => 'text', 'title' => 'text', 'why' => 'text',
            'applies_when' => 'text', 'origin' => 'text', 'origin_mind' => 'text', 'origin_id' => 'uuid',
            'evidence' => 'text', 'happened_from' => 'moment', 'happened_to' => 'moment',
            'happened_in_mind' => 'text', 'happened_in_id' => 'uuid', 'happened_shape' => 'shape',
            'recorded_at' => 'moment', 'recorded_in_mind' => 'text', 'recorded_in_id' => 'uuid',
            'recorded_shape' => 'shape', 'properties' => 'json', 'made_by' => 'text', 'deleted_at' => 'moment',
        ],
        'memory_notes' => [
            'mind' => 'text', 'id' => 'uuid', 'memory_id' => 'uuid', 'text' => 'text', 'made_by' => 'text',
            'written_at' => 'moment',
        ],
        'memory_references' => [
            'mind' => 'text', 'id' => 'uuid', 'memory_id' => 'uuid', 'address' => 'text', 'small_copy' => 'json',
            'gone_at' => 'moment', 'broken_at' => 'moment', 'made_by' => 'text', 'added_at' => 'moment',
        ],
        'memory_aliases' => [
            'mind' => 'text', 'id' => 'uuid', 'memory_id' => 'uuid', 'alias' => 'text', 'made_by' => 'text',
        ],
        'memory_links' => [
            'mind' => 'text', 'id' => 'uuid', 'from_id' => 'uuid', 'to_mind' => 'text', 'to_id' => 'uuid',
            'type' => 'text', 'status' => 'text', 'made_by' => 'text', 'made_at' => 'moment',
        ],
    ];

    /** How a moment is read: as App\Domain\Memory\Moment writes it, in UTC with microseconds. */
    private const string MOMENT = 'YYYY-MM-DD"T"HH24:MI:SS.US"+00:00"';

    public function __construct(private PDO $pdo, private ClockInterface $clock)
    {
    }

    public function nextId(): Id
    {
        $id = Id::from(Uuid7::at($this->clock->now()));

        return $id instanceof Id ? $id : throw new RuntimeException('Cannot make an id.');
    }

    public function memory(MemoryRef $ref): ?Memory
    {
        $row = $this->row(Table::Memories, $ref->mind, $ref->id);

        return $row === null ? null : self::made(Memory::fromRow($row));
    }

    public function startingBetween(Mind $mind, Kind $kind, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $rows = $this->rows(
            Table::Memories,
            'mind = ? AND kind = ? AND deleted_at IS NULL AND happened_from BETWEEN ?::timestamptz AND ?::timestamptz'
            . ' ORDER BY happened_from, id',
            [$mind->value, $kind->value, Moment::write($from), Moment::write($to)],
        );

        return array_map(static fn (array $row): Memory => self::made(Memory::fromRow($row)), $rows);
    }

    public function note(Mind $mind, Id $id): ?Note
    {
        $row = $this->row(Table::Notes, $mind, $id);

        return $row === null ? null : self::made(Note::fromRow($row));
    }

    public function reference(Mind $mind, Id $id): ?Reference
    {
        $row = $this->row(Table::References, $mind, $id);

        return $row === null ? null : self::made(Reference::fromRow($row));
    }

    public function referenceAt(string $address): ?Reference
    {
        $rows = $this->rows(Table::References, 'address = ? ORDER BY mind LIMIT 1', [$address]);

        return $rows === [] ? null : self::made(Reference::fromRow($rows[0]));
    }

    public function referencesOf(MemoryRef $memory): array
    {
        $rows = $this->rows(Table::References, 'mind = ? AND memory_id = ?::uuid ORDER BY added_at, id', [
            $memory->mind->value,
            $memory->id->asString(),
        ]);

        return array_map(static fn (array $row): Reference => self::made(Reference::fromRow($row)), $rows);
    }

    public function alias(Mind $mind, Id $id): ?Alias
    {
        $row = $this->row(Table::Aliases, $mind, $id);

        return $row === null ? null : self::made(Alias::fromRow($row));
    }

    public function aliasesOf(MemoryRef $memory): array
    {
        $rows = $this->rows(Table::Aliases, 'mind = ? AND memory_id = ?::uuid ORDER BY alias', [
            $memory->mind->value,
            $memory->id->asString(),
        ]);

        return array_map(static fn (array $row): Alias => self::made(Alias::fromRow($row)), $rows);
    }

    public function link(Mind $mind, Id $id): ?Link
    {
        $row = $this->row(Table::Links, $mind, $id);

        return $row === null ? null : self::made(Link::fromRow($row));
    }

    public function linkBetween(MemoryRef $from, MemoryRef $to, LinkType $type): ?Link
    {
        $rows = $this->rows(
            Table::Links,
            'mind = ? AND from_id = ?::uuid AND to_mind = ? AND to_id = ?::uuid AND type = ?',
            [$from->mind->value, $from->id->asString(), $to->mind->value, $to->id->asString(), $type->value],
        );

        return $rows === [] ? null : self::made(Link::fromRow($rows[0]));
    }

    public function record(Action $action, array $changes): ?ChangedMeanwhile
    {
        try {
            $this->pdo->beginTransaction();
            $this->pdo->prepare("SELECT set_config('brain.action_id', ?, true)")->execute([$action->id->asString()]);
            $changed = [];
            foreach ($changes as $change) {
                $current = $this->row($change->key->table, $change->key->mind, $change->key->id, forUpdate: true);
                if (!$change->expects($current)) {
                    $changed[] = $change->key;
                }
            }
            if ($changed !== []) {
                $this->pdo->rollBack();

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
            $this->pdo->commit();

            return null;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw new RuntimeException(
                "The action \"{$action->reason}\" could not be recorded: {$e->getMessage()}",
                previous: $e,
            );
        }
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
        foreach (self::fetched($statement) as $change) {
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
            self::fetched($statement),
        );
    }

    /** @return array<string, mixed>|null the row, as the change log keeps it */
    private function row(Table $table, Mind $mind, Id $id, bool $forUpdate = false): ?array
    {
        $rows = $this->rows($table, 'mind = ? AND id = ?::uuid' . ($forUpdate ? ' FOR UPDATE' : ''), [
            $mind->value,
            $id->asString(),
        ]);

        return $rows[0] ?? null;
    }

    /**
     * The rows of a table that match the condition, as the change log keeps them.
     *
     * @param list<string|null> $parameters
     * @return list<array<string, mixed>>
     */
    private function rows(Table $table, string $where, array $parameters): array
    {
        $columns = self::COLUMNS[$table->value];
        $read = [];
        foreach ($columns as $column => $type) {
            $read[] = match ($type) {
                'shape' => "ST_AsGeoJSON({$column}, 7) AS {$column}",
                'moment' => "to_char({$column} AT TIME ZONE 'UTC', '" . self::MOMENT . "') AS {$column}",
                default => $column,
            };
        }
        $statement = $this->pdo->prepare('SELECT ' . implode(', ', $read) . " FROM {$table->value} WHERE {$where}");
        $statement->execute($parameters);
        $rows = [];
        foreach (self::fetched($statement) as $found) {
            $row = [];
            foreach ($columns as $column => $type) {
                $value = $found[$column] ?? null;
                $row[$column] = match (true) {
                    $value === null => null,
                    $type === 'json' => Json::object(self::decoded($value)),
                    $type === 'shape' => self::made(Shape::from($value, $column))->asGeoJson(),
                    default => $value,
                };
            }
            $rows[] = $row;
        }

        return $rows;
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
        $columns = self::COLUMNS[$table->value];
        $this->pdo->prepare(
            "INSERT INTO {$table->value} (" . implode(', ', array_keys($columns)) . ') VALUES ('
            . implode(', ', array_map(self::placeholder(...), $columns)) . ')',
        )->execute(self::values($columns, $row));
    }

    /** @param array<string, mixed> $row */
    private function update(RowKey $key, array $row): void
    {
        $columns = self::COLUMNS[$key->table->value];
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
        foreach (self::fetched($statement) as $row) {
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

    /**
     * The rows a query gave, each value as text (PostgreSQL's own text form; the queries read no
     * numbers) or null.
     *
     * @return list<array<string, string|null>>
     */
    private static function fetched(PDOStatement $statement): array
    {
        $rows = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $found) {
            $row = [];
            foreach (is_array($found) ? $found : [] as $column => $value) {
                $row[(string) $column] = $value === null || is_string($value)
                    ? $value
                    : throw new RuntimeException("The database gave a value of {$column} that is not text");
            }
            $rows[] = $row;
        }

        return $rows;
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

    /** @return array<mixed> */
    private static function decoded(string $json): array
    {
        try {
            $value = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException('JSON kept that is not JSON', previous: $e);
        }

        return is_array($value) ? $value : throw new RuntimeException('JSON kept that is not an object');
    }

    /** @return array<string, mixed>|null */
    private static function rowFromJson(?string $json): ?array
    {
        return $json === null ? null : Json::object(self::decoded($json));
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

    /**
     * @template T of object
     * @param T|InvalidValue $made
     * @return T
     */
    private static function made(object $made): object
    {
        return $made instanceof InvalidValue
            ? throw new RuntimeException("A row kept in the database is not valid: {$made->field} {$made->problem}")
            : $made;
    }
}
