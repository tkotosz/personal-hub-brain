<?php

declare(strict_types=1);

namespace App\Infrastructure\Memory;

use App\Domain\ChangeLog\Table;
use App\Domain\Meaning\Embedding;
use App\Domain\Meaning\MemoryVectors;
use App\Domain\Meaning\StaleMemory;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use RuntimeException;

/**
 * The memories' vectors over the in-memory store, for the tests: marked stale by every change to a
 * memory, its notes or its aliases, as the database's triggers do (the store tells the ledger);
 * the latest changed first.
 */
final readonly class InMemoryMemoryVectors implements MemoryVectors
{
    public function __construct(private InMemoryMemoryStore $store)
    {
    }

    public function stale(int $most): array
    {
        $ledger = $this->store->vectorLedger();

        return array_map(
            fn (array $stale): StaleMemory => $this->staleMemory($stale[0], $stale[1]),
            array_slice($ledger->staleOnes(), 0, $most),
        );
    }

    public function keep(StaleMemory $memory, string $hash, Embedding $embedding): void
    {
        $this->store->vectorLedger()->keep($memory->memory, $memory->change, $hash, $embedding);
    }

    public function unchanged(StaleMemory $memory): void
    {
        $this->store->vectorLedger()->confirm($memory->memory, $memory->change);
    }

    public function remove(StaleMemory $memory): void
    {
        $this->store->vectorLedger()->remove($memory->memory, $memory->change);
    }

    public function markAllStale(): int
    {
        $memories = array_map(
            static fn (array $row): Memory => self::made(Memory::fromRow($row)),
            $this->store->table(Table::Memories),
        );
        // as PostgreSQL marks them: those that never happened first, then by when they happened, so
        // the latest are embedded first
        usort($memories, static fn (Memory $a, Memory $b): int => $a->happenedAt?->from <=> $b->happenedAt?->from);
        foreach ($memories as $memory) {
            $this->store->vectorLedger()->forgetHash($memory->ref);
        }

        return count($memories);
    }

    private function staleMemory(MemoryRef $ref, int $change): StaleMemory
    {
        $memory = $this->store->memory($ref);
        $kept = $this->store->vectorLedger()->kept($ref);
        $aliases = array_map(static fn ($alias): string => $alias->name, $this->store->aliasesOf($ref));
        usort($aliases, static fn (string $a, string $b): int => strcmp(mb_strtolower($a), mb_strtolower($b)));
        $notes = array_map(static fn ($note): string => $note->text, $this->store->notesOf($ref));

        return new StaleMemory(
            $ref,
            $change,
            $memory === null || $memory->isDeleted() ? null : $memory->kind,
            $memory->title ?? '',
            $aliases,
            implode("\n", $notes),
            $memory->origin->evidence ?? '',
            $memory->properties ?? [],
            $kept[0] ?? null,
            $kept === null ? null : $kept[1]->model,
        );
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
