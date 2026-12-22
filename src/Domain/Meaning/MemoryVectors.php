<?php

declare(strict_types=1);

namespace App\Domain\Meaning;

use RuntimeException;

/**
 * Each memory's vector, as derived data like its search row: kept up to date from the memories, not
 * part of the change log, made again from them at any time. A change to a memory's search row (its
 * title, aliases, notes, properties, deleted or not) marks its vector stale, in the same
 * transaction.
 */
interface MemoryVectors
{
    /**
     * The memories marked stale, the latest changed first, at most `$most`.
     *
     * @param positive-int $most
     * @return list<StaleMemory>
     * @throws RuntimeException the store is down
     */
    public function stale(int $most): array;

    /**
     * The memory's vector kept, made from the text with this hash; it stays stale when it changed
     * since `stale()` gave it.
     *
     * @throws RuntimeException the store is down
     */
    public function keep(StaleMemory $memory, string $hash, Embedding $embedding): void;

    /**
     * The vector kept is still right (its text did not change); it stays stale when the memory
     * changed since.
     *
     * @throws RuntimeException the store is down
     */
    public function unchanged(StaleMemory $memory): void;

    /**
     * A gone or deleted memory's vector removed; kept stale when it changed since (restored).
     *
     * @throws RuntimeException the store is down
     */
    public function remove(StaleMemory $memory): void;

    /**
     * Every memory marked stale with no text hash kept, so each is embedded again (a new model
     * version): how many.
     *
     * @throws RuntimeException the store is down
     */
    public function markAllStale(): int;
}
