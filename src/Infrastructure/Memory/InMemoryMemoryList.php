<?php

declare(strict_types=1);

namespace App\Infrastructure\Memory;

use App\Application\ListMemories\ReadModel\ListFilters;
use App\Application\ListMemories\ReadModel\MemoryList;
use App\Application\ListMemories\ReadModel\MemoryPage;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\Id;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Memory;
use App\Domain\Memory\Mind;
use RuntimeException;

/** ListMemories' read model over the in-memory store's rows, for the tests; ordered as PostgresMemoryList. */
final readonly class InMemoryMemoryList implements MemoryList
{
    public function __construct(private InMemoryMemoryStore $store)
    {
    }

    public function page(ListFilters $filters, int $first, ?Id $after): MemoryPage
    {
        $owners = array_values(array_filter(
            array_map(self::memory(...), $this->store->table(Table::Memories)),
            static fn (Memory $memory): bool => $memory->ref->mind === Mind::Owner,
        ));
        usort($owners, self::latestFirst(...));
        $passes = static fn (Memory $memory): bool => self::passes($memory, $filters);
        $total = count(array_filter($owners, $passes));
        if ($after !== null) {
            // the memory the page goes on after keeps its place, though it may be deleted since
            $position = array_find_key($owners, static fn (Memory $memory): bool => $memory->ref->id->equals($after));
            $owners = $position === null ? [] : array_slice($owners, $position + 1);
        }
        $listed = array_values(array_filter($owners, $passes));

        return new MemoryPage(array_slice($listed, 0, $first), count($listed) > $first, $total);
    }

    /** The latest start first, those without a time last (null sorts lowest), alike the latest recorded. */
    private static function latestFirst(Memory $a, Memory $b): int
    {
        return $b->happenedAt?->from <=> $a->happenedAt?->from
            ?: $b->recordedAt <=> $a->recordedAt
            ?: strcmp($b->ref->id->asString(), $a->ref->id->asString());
    }

    private static function passes(Memory $memory, ListFilters $filters): bool
    {
        $at = $memory->happenedAt;

        return $memory->kind === $filters->kind
            && !$memory->isDeleted()
            && ($filters->from === null || ($at !== null && $at->to >= $filters->from))
            && ($filters->to === null || ($at !== null && $at->from <= $filters->to));
    }

    /** @param array<string, mixed> $row */
    private static function memory(array $row): Memory
    {
        $memory = Memory::fromRow($row);

        return $memory instanceof InvalidValue
            ? throw new RuntimeException("A row kept in memory is not valid: {$memory->field} {$memory->problem}")
            : $memory;
    }
}
