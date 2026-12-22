<?php

declare(strict_types=1);

namespace App\Infrastructure\Memory;

use App\Domain\Guidance\Guidance;
use App\Domain\Guidance\GuidanceBook;
use App\Domain\Memory\MemoryRef;

/** Which memories guide the agents, in memory, for the tests. */
final class InMemoryGuidanceBook implements GuidanceBook
{
    /** @var array<string, Guidance> by memory */
    private array $kept = [];

    public function __construct(private readonly InMemoryMemoryStore $store)
    {
    }

    public function all(): array
    {
        // a memory whose making was undone takes its guidance with it, as the database's cascade does
        $all = array_values(array_filter(
            $this->kept,
            fn (Guidance $guidance): bool => $this->store->memory($guidance->memory) !== null,
        ));
        usort($all, static fn (Guidance $a, Guidance $b): int => $a->askedAt <=> $b->askedAt
            ?: strcmp($a->memory->id->asString(), $b->memory->id->asString()));

        return $all;
    }

    public function of(MemoryRef $memory): ?Guidance
    {
        return $this->store->memory($memory) === null ? null : $this->kept[$memory->asString()] ?? null;
    }

    public function keep(Guidance $guidance): void
    {
        $this->kept[$guidance->memory->asString()] = $guidance;
    }

    public function remove(MemoryRef $memory): void
    {
        unset($this->kept[$memory->asString()]);
    }
}
