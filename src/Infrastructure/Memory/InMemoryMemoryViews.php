<?php

declare(strict_types=1);

namespace App\Infrastructure\Memory;

use App\Application\GetMemory\ReadModel\LinkedMemory;
use App\Application\GetMemory\ReadModel\MemoryView;
use App\Application\GetMemory\ReadModel\MemoryViews;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Link;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\Note;
use App\Domain\Memory\Reference;
use RuntimeException;

/** GetMemory's read model over the in-memory store's rows, for the tests; ordered as PostgresMemoryViews. */
final readonly class InMemoryMemoryViews implements MemoryViews
{
    public function __construct(private InMemoryMemoryStore $store)
    {
    }

    public function view(MemoryRef $memory): ?MemoryView
    {
        $found = $this->store->memory($memory);
        if ($found === null) {
            return null;
        }
        $notes = array_map(
            static fn (array $row): Note => self::made(Note::fromRow($row)),
            $this->rowsOf(Table::Notes, $memory),
        );
        usort($notes, static fn (Note $a, Note $b): int => $a->writtenAt <=> $b->writtenAt);
        $references = array_map(
            static fn (array $row): Reference => self::made(Reference::fromRow($row)),
            $this->rowsOf(Table::References, $memory),
        );
        usort($references, static fn (Reference $a, Reference $b): int => strcmp($a->address, $b->address));

        return new MemoryView(
            $found,
            $notes,
            $references,
            $this->store->aliasesOf($memory),
            $this->links($memory),
            $found->happenedIn === null ? null : $this->store->memory($found->happenedIn),
            ...$this->happenedIn($memory),
        );
    }

    /** @return list<LinkedMemory> the links from it and to it, oldest first, each with its other end */
    private function links(MemoryRef $memory): array
    {
        $links = [];
        foreach ($this->store->table(Table::Links) as $row) {
            $link = self::made(Link::fromRow($row));
            $outgoing = $link->from->equals($memory);
            if (!$outgoing && !$link->to->equals($memory)) {
                continue;
            }
            $other = $this->store->memory($outgoing ? $link->to : $link->from);
            if ($other !== null) {
                $links[] = new LinkedMemory(
                    $link,
                    $outgoing,
                    $other->ref,
                    $other->kind,
                    $other->title,
                    $other->isDeleted(),
                );
            }
        }
        usort($links, static fn (LinkedMemory $a, LinkedMemory $b): int => $a->link->madeAt <=> $b->link->madeAt);

        return $links;
    }

    /** @return array{list<Memory>, int} the latest that happened in it, not deleted, newest first; how many */
    private function happenedIn(MemoryRef $memory): array
    {
        $here = array_values(array_filter(
            array_map(
                static fn (array $row): Memory => self::made(Memory::fromRow($row)),
                $this->store->table(Table::Memories),
            ),
            static fn (Memory $other): bool => !$other->isDeleted()
                && $other->happenedIn !== null && $other->happenedIn->equals($memory),
        ));
        // newest first; without a time last (null sorts lowest), as PostgreSQL's DESC NULLS LAST
        $newestFirst = static fn (Memory $memory): array => [$memory->happenedAt?->from, $memory->ref->id->asString()];
        usort($here, static fn (Memory $a, Memory $b): int => $newestFirst($b) <=> $newestFirst($a));

        return [array_slice($here, 0, MemoryView::HAPPENED_HERE), count($here)];
    }

    /** @return list<array<string, mixed>> the rows of a note, reference or alias table that belong to the memory */
    private function rowsOf(Table $table, MemoryRef $memory): array
    {
        return array_values(array_filter(
            $this->store->table($table),
            static fn (array $row): bool => $row['mind'] === $memory->mind->value
                && $row['memory_id'] === $memory->id->asString(),
        ));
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
