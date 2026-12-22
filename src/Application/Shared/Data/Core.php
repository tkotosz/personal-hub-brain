<?php

declare(strict_types=1);

namespace App\Application\Shared\Data;

use App\Domain\Memory\MemoryRef;
use DateTimeImmutable;

/** The memories every conversation starts with, and those closest to getting in, at one moment. */
final readonly class Core
{
    /** How long the core may be, in characters. */
    public const int LONGEST = 10_000;
    /** The least a memory's votes count together for it to be in the core: one vote of an agent's for 60 days. */
    public const float LEAST_SCORE = 0.5;
    /** How many of those not in it are told. */
    public const int MOST_NEXT = 20;

    /**
     * @param list<CoreMemory> $memories in the core, the highest score first
     * @param list<CoreMemory> $next not in it, the highest score first
     */
    public function __construct(
        public array $memories,
        public array $next,
        public int $length,
        public DateTimeImmutable $at,
    ) {
    }

    public function has(MemoryRef $memory): bool
    {
        return array_any(
            $this->memories,
            static fn (CoreMemory $in): bool => $in->voted->memory->equals($memory),
        );
    }
}
