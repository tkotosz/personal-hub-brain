<?php

declare(strict_types=1);

namespace App\Infrastructure\Memory;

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
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Link;
use App\Domain\Memory\LinkType;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Mind;
use App\Domain\Memory\Note;
use App\Domain\Memory\Reference;
use DateTimeImmutable;
use RuntimeException;

/**
 * The memory store in memory, for the tests: the same rows and change log a database keeps, in
 * arrays. Its ids are counted, so a test knows them: the first made ends in 1, the next in 2. What
 * a real store records in the outbox is kept in a list (`announced()`).
 */
final class InMemoryMemoryStore implements MemoryStore
{
    /** @var array<string, array<string, array<string, array<string, mixed>>>> each table's rows, by mind and id */
    private array $rows = [];

    /** @var list<RecordedAction> every action recorded, oldest first */
    private array $log = [];

    /** @var list<Announcement> everything announced, in order */
    private array $announced = [];

    /** @var array<string, Id> the undo that took each action back, by the action's id */
    private array $undoneBy = [];

    /** @var int<0, max> */
    private int $made = 0;

    private InMemoryVectorLedger $vectors;

    public function __construct()
    {
        $this->vectors = new InMemoryVectorLedger();
    }

    /** The vectors' staleness and the vectors kept: every change to a memory, its notes or its aliases marks it. */
    public function vectorLedger(): InMemoryVectorLedger
    {
        return $this->vectors;
    }

    public function nextId(): Id
    {
        $this->made++;
        $id = Id::from(sprintf('00000000-0000-7000-8000-%012d', $this->made));

        return $id instanceof Id ? $id : throw new RuntimeException('Cannot make an id.');
    }

    public function memory(MemoryRef $ref): ?Memory
    {
        $row = $this->row(Table::Memories, $ref->mind, $ref->id);

        return $row === null ? null : self::made(Memory::fromRow($row));
    }

    public function startingBetween(Mind $mind, Kind $kind, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var list<array{DateTimeImmutable, Memory}> $found each with its start */
        $found = [];
        foreach ($this->rows[Table::Memories->value][$mind->value] ?? [] as $row) {
            $memory = self::made(Memory::fromRow($row));
            $start = $memory->happenedAt?->from;
            $within = $start !== null && $start >= $from && $start <= $to;
            if ($within && $memory->kind === $kind && !$memory->isDeleted()) {
                $found[] = [$start, $memory];
            }
        }
        usort($found, static fn (array $a, array $b): int => $a[0] <=> $b[0]
            ?: strcmp($a[1]->ref->id->asString(), $b[1]->ref->id->asString()));

        return array_column($found, 1);
    }

    public function note(Mind $mind, Id $id): ?Note
    {
        $row = $this->row(Table::Notes, $mind, $id);

        return $row === null ? null : self::made(Note::fromRow($row));
    }

    public function notesOf(MemoryRef $memory): array
    {
        $notes = [];
        foreach ($this->rowsOf(Table::Notes, $memory) as $row) {
            $notes[] = self::made(Note::fromRow($row));
        }
        usort($notes, static fn (Note $a, Note $b): int => $a->writtenAt <=> $b->writtenAt
            ?: strcmp($a->id->asString(), $b->id->asString()));

        return $notes;
    }

    public function reference(Mind $mind, Id $id): ?Reference
    {
        $row = $this->row(Table::References, $mind, $id);

        return $row === null ? null : self::made(Reference::fromRow($row));
    }

    public function referenceAt(string $address, array $minds): ?Reference
    {
        foreach ($minds as $mind) {
            $reference = $this->referenceIn($mind, $address);
            if ($reference !== null) {
                return $reference;
            }
        }

        return null;
    }

    public function referenceIn(Mind $mind, string $address): ?Reference
    {
        foreach ($this->table(Table::References) as $row) {
            if ($row['address'] === $address && $row['mind'] === $mind->value) {
                return self::made(Reference::fromRow($row));
            }
        }

        return null;
    }

    public function referencesOf(MemoryRef $memory): array
    {
        $references = [];
        foreach ($this->rowsOf(Table::References, $memory) as $row) {
            $references[] = self::made(Reference::fromRow($row));
        }
        usort($references, static fn (Reference $a, Reference $b): int => $a->addedAt <=> $b->addedAt
            ?: strcmp($a->id->asString(), $b->id->asString()));

        return $references;
    }

    public function alias(Mind $mind, Id $id): ?Alias
    {
        $row = $this->row(Table::Aliases, $mind, $id);

        return $row === null ? null : self::made(Alias::fromRow($row));
    }

    public function aliasesOf(MemoryRef $memory): array
    {
        $aliases = [];
        foreach ($this->rowsOf(Table::Aliases, $memory) as $row) {
            $aliases[] = self::made(Alias::fromRow($row));
        }
        usort($aliases, static fn (Alias $a, Alias $b): int => strcmp($a->name, $b->name));

        return $aliases;
    }

    public function link(Mind $mind, Id $id): ?Link
    {
        $row = $this->row(Table::Links, $mind, $id);

        return $row === null ? null : self::made(Link::fromRow($row));
    }

    public function linkBetween(MemoryRef $from, MemoryRef $to, LinkType $type): ?Link
    {
        foreach ($this->table(Table::Links) as $row) {
            $link = self::made(Link::fromRow($row));
            if ($link->from->equals($from) && $link->to->equals($to) && $link->type === $type) {
                return $link;
            }
        }

        return null;
    }

    public function linksFrom(MemoryRef $from, LinkType $type): array
    {
        $links = [];
        foreach ($this->table(Table::Links) as $row) {
            $link = self::made(Link::fromRow($row));
            if ($link->from->equals($from) && $link->type === $type) {
                $links[] = $link;
            }
        }
        usort($links, static fn (Link $a, Link $b): int => $a->madeAt <=> $b->madeAt
            ?: strcmp($a->id->asString(), $b->id->asString()));

        return $links;
    }

    public function record(Action $action, array $changes): ?ChangedMeanwhile
    {
        $changed = [];
        foreach ($changes as $change) {
            if (!$change->expects($this->row($change->key->table, $change->key->mind, $change->key->id))) {
                $changed[] = $change->key;
            }
        }
        if ($changed !== []) {
            return new ChangedMeanwhile($changed);
        }
        foreach ($changes as $change) {
            $key = $change->key;
            if ($change->after === null) {
                unset($this->rows[$key->table->value][$key->mind->value][$key->id->asString()]);
            } else {
                $this->rows[$key->table->value][$key->mind->value][$key->id->asString()] = $change->after;
            }
        }
        foreach ($changes as $change) {
            $memory = self::memoryOf($change);
            if ($memory !== null) {
                $this->vectors->stale($memory);
            }
        }
        $this->log[] = new RecordedAction($action, $changes, null);
        $now = array_map(
            fn (MemoryRef $ref): MemoryNow => MemoryNow::read($this, $ref),
            Announcements::touched($changes),
        );
        array_push($this->announced, ...Announcements::of($action, $changes, $now));
        if ($action->undoes !== null) {
            $this->undoneBy[$action->undoes->asString()] = $action->id;
        }

        return null;
    }

    public function resendSearchDocuments(string $reindexId): int
    {
        $ids = array_keys($this->rows[Table::Memories->value][Mind::Owner->value] ?? []);
        sort($ids);
        $count = 0;
        foreach ($ids as $id) {
            $memory = self::made(Memory::fromRow($this->rows[Table::Memories->value][Mind::Owner->value][$id]));
            if (!$memory->isDeleted()) {
                $this->announced[] = Announcements::searchDocumentUpdated(
                    $memory,
                    $this->notesOf($memory->ref),
                    $this->aliasesOf($memory->ref),
                    $this->referencesOf($memory->ref),
                );
                ++$count;
            }
        }
        $this->announced[] = Announcements::reindexCompleted($reindexId, $count);

        return $count;
    }

    public function recorded(Id $action): ?RecordedAction
    {
        foreach ($this->log as $recorded) {
            if ($recorded->action->id->equals($action)) {
                return new RecordedAction(
                    $recorded->action,
                    $recorded->changes,
                    $this->undoneBy[$action->asString()] ?? null,
                );
            }
        }

        return null;
    }

    public function laterActionsChanging(Id $after, array $rows): array
    {
        $later = [];
        $past = false;
        foreach ($this->log as $recorded) {
            if ($past && self::changesAny($recorded, $rows)) {
                $later[] = $recorded->action;
            }
            $past = $past || $recorded->action->id->equals($after);
        }

        return $later;
    }

    public function rowsPointingAt(MemoryRef $memory): array
    {
        $rows = [];
        foreach ([Table::Notes, Table::References, Table::Aliases] as $table) {
            foreach ($this->rowsOf($table, $memory) as $row) {
                $rows[] = RowKey::of($table, $row);
            }
        }
        foreach ($this->table(Table::Links) as $row) {
            $link = self::made(Link::fromRow($row));
            if ($link->from->equals($memory) || $link->to->equals($memory)) {
                $rows[] = RowKey::of(Table::Links, $row);
            }
        }
        foreach ($this->table(Table::Memories) as $row) {
            if (self::made(Memory::fromRow($row))->pointsAt($memory)) {
                $rows[] = RowKey::of(Table::Memories, $row);
            }
        }

        return $rows;
    }

    /**
     * Every action recorded, oldest first: what a test checks to tell whether anything was.
     *
     * @return list<RecordedAction>
     */
    public function log(): array
    {
        return $this->log;
    }

    /**
     * Everything announced, oldest first: what a real store records in the outbox.
     *
     * @return list<Announcement>
     */
    public function announced(): array
    {
        return $this->announced;
    }

    /** @return array<string, mixed>|null */
    private function row(Table $table, Mind $mind, Id $id): ?array
    {
        return $this->rows[$table->value][$mind->value][$id->asString()] ?? null;
    }

    /**
     * Every row of the table, in every mind, as the change log keeps them: what the read models
     * kept in memory read.
     *
     * @return list<array<string, mixed>>
     */
    public function table(Table $table): array
    {
        return array_merge(...array_values(array_map(array_values(...), $this->rows[$table->value] ?? [])));
    }

    /** @return list<array<string, mixed>> the rows of a note, reference or alias table that belong to the memory */
    private function rowsOf(Table $table, MemoryRef $memory): array
    {
        $rows = [];
        foreach ($this->table($table) as $row) {
            if ($row['mind'] === $memory->mind->value && $row['memory_id'] === $memory->id->asString()) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /** @param list<RowKey> $rows */
    private static function changesAny(RecordedAction $recorded, array $rows): bool
    {
        foreach ($recorded->changes as $change) {
            foreach ($rows as $row) {
                if ($change->key->equals($row)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** The memory a change to it, its notes or its aliases belongs to; none for other tables. */
    private static function memoryOf(RowChange $change): ?MemoryRef
    {
        $key = $change->key;
        if ($key->table === Table::Memories) {
            return new MemoryRef($key->mind, $key->id);
        }
        if ($key->table !== Table::Notes && $key->table !== Table::Aliases) {
            return null;
        }
        $row = $change->after ?? $change->before ?? [];
        $id = Id::from(is_string($row['memory_id'] ?? null) ? $row['memory_id'] : '');

        return $id instanceof Id ? new MemoryRef($key->mind, $id) : null;
    }

    /**
     * @template T of object
     * @param T|InvalidValue $made
     * @return T
     */
    private static function made(object $made): object
    {
        return $made instanceof InvalidValue
            ? throw new RuntimeException("A row kept in memory is not valid: {$made->field} {$made->problem}")
            : $made;
    }
}
