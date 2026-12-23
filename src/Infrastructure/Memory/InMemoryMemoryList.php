<?php

declare(strict_types=1);

namespace App\Infrastructure\Memory;

use App\Application\ListMemories\ReadModel\ListedMemory;
use App\Application\ListMemories\ReadModel\ListFilters;
use App\Application\ListMemories\ReadModel\ListOrder;
use App\Application\ListMemories\ReadModel\MemoryList;
use App\Application\ListMemories\ReadModel\MemoryPage;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\Id;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Link;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\Mind;
use RuntimeException;

/** ListMemories' read model over the in-memory store's rows, for the tests; ordered as PostgresMemoryList. */
final readonly class InMemoryMemoryList implements MemoryList
{
    public function __construct(private InMemoryMemoryStore $store)
    {
    }

    public function page(
        ListFilters $filters,
        ListOrder $order,
        array $scores,
        array $reached,
        int $first,
        ?Id $after,
    ): MemoryPage {
        $ofTheMind = array_values(array_filter(
            array_map(self::memory(...), $this->store->table(Table::Memories)),
            static fn (Memory $memory): bool => $memory->ref->mind === $filters->mind,
        ));
        $score = static fn (Memory $memory): float => $scores[$memory->ref->id->asString()] ?? 0.0;
        usort($ofTheMind, match ($order) {
            ListOrder::Latest => self::latestFirst(...),
            ListOrder::Score => static fn (Memory $a, Memory $b): int => $score($b) <=> $score($a)
                ?: ($b->happenedAt->from ?? $b->recordedAt) <=> ($a->happenedAt->from ?? $a->recordedAt)
                ?: self::latestRecordedFirst($a, $b),
        });
        $passes = static fn (Memory $memory): bool => self::passes($memory, $filters);
        $total = count(array_filter($ofTheMind, $passes));
        if ($after !== null) {
            // the memory the page goes on after keeps its place, though it may be deleted since
            $position = array_find_key(
                $ofTheMind,
                static fn (Memory $memory): bool => $memory->ref->id->equals($after),
            );
            $ofTheMind = $position === null ? [] : array_slice($ofTheMind, $position + 1);
        }
        $listed = array_values(array_filter($ofTheMind, $passes));

        return new MemoryPage(
            array_map(fn (Memory $memory): ListedMemory => new ListedMemory(
                $memory,
                $score($memory),
                $this->links($memory->ref, $reached),
            ), array_slice($listed, 0, $first)),
            count($listed) > $first,
            $total,
        );
    }

    /** The latest start first, those without a time last (null sorts lowest), alike the latest recorded. */
    private static function latestFirst(Memory $a, Memory $b): int
    {
        return $b->happenedAt?->from <=> $a->happenedAt?->from ?: self::latestRecordedFirst($a, $b);
    }

    private static function latestRecordedFirst(Memory $a, Memory $b): int
    {
        return $b->recordedAt <=> $a->recordedAt
            ?: strcmp($b->ref->id->asString(), $a->ref->id->asString());
    }

    private static function passes(Memory $memory, ListFilters $filters): bool
    {
        $at = $memory->happenedAt;

        return ($filters->kind === null || $memory->kind === $filters->kind)
            && !$memory->isDeleted()
            && ($filters->from === null || ($at !== null && $at->to >= $filters->from))
            && ($filters->to === null || ($at !== null && $at->from <= $filters->to));
    }

    /** @param non-empty-list<Mind> $reached */
    private function links(MemoryRef $memory, array $reached): int
    {
        $links = 0;
        foreach ($this->store->table(Table::Links) as $row) {
            $link = Link::fromRow($row);
            if ($link instanceof InvalidValue) {
                throw new RuntimeException("A row kept in memory is not valid: {$link->field} {$link->problem}");
            }
            $others = [
                ...($link->from->equals($memory) ? [$link->to] : []),
                ...($link->to->equals($memory) ? [$link->from] : []),
            ];
            foreach ($others as $other) {
                $links += in_array($other->mind, $reached, true)
                    && $this->store->memory($other)?->isDeleted() === false ? 1 : 0;
            }
        }

        return $links;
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
