<?php

declare(strict_types=1);

namespace App\Infrastructure\Memory;

use App\Domain\Meaning\Embedding;
use App\Domain\Memory\MemoryRef;

/**
 * What the database keeps in `memory_vectors`, in arrays: which memories' vectors are stale (with
 * the number of the change that made them stale), and the vectors kept, each with the hash of the
 * text it was made from. The memory store marks a memory stale by every change to it, its notes or
 * its aliases, as the database's triggers do; the in-memory vectors and the in-memory search read
 * and write it.
 */
final class InMemoryVectorLedger
{
    /** @var array<string, array{MemoryRef, int}> the memories whose vectors are stale, by ref: the change that marked them */
    private array $stale = [];

    /** @var array<string, array{?string, Embedding}> each memory's vector, by ref: the hash of its text, and it */
    private array $kept = [];

    /** @var int<0, max> the changes that marked a vector stale, counted */
    private int $changes = 0;

    public function stale(MemoryRef $memory): void
    {
        $this->stale[$memory->asString()] = [$memory, ++$this->changes];
    }

    /**
     * The stale memories, the latest changed first.
     *
     * @return list<array{MemoryRef, int}>
     */
    public function staleOnes(): array
    {
        $stale = array_values($this->stale);
        usort($stale, static fn (array $a, array $b): int => $b[1] <=> $a[1]);

        return $stale;
    }

    /** @return array{?string, Embedding}|null the hash of the text the vector was made from (null: forgotten), and it */
    public function kept(MemoryRef $memory): ?array
    {
        return $this->kept[$memory->asString()] ?? null;
    }

    /** The vector kept, and the memory not stale any more unless it changed again since `$change`. */
    public function keep(MemoryRef $memory, int $change, string $hash, Embedding $embedding): void
    {
        $this->kept[$memory->asString()] = [$hash, $embedding];
        $this->confirm($memory, $change);
    }

    /** The memory not stale any more unless it changed again since `$change`. */
    public function confirm(MemoryRef $memory, int $change): void
    {
        $key = $memory->asString();
        if (($this->stale[$key][1] ?? null) === $change) {
            unset($this->stale[$key]);
        }
    }

    /** The vector removed, unless the memory changed again since `$change`. */
    public function remove(MemoryRef $memory, int $change): void
    {
        $key = $memory->asString();
        if (($this->stale[$key][1] ?? null) === $change) {
            unset($this->stale[$key], $this->kept[$key]);
        }
    }

    /** The memory's text hash forgotten, so its vector is made again; it is stale. */
    public function forgetHash(MemoryRef $memory): void
    {
        $key = $memory->asString();
        if (isset($this->kept[$key])) {
            $this->kept[$key][0] = null;
        }
        $this->stale($memory);
    }
}
