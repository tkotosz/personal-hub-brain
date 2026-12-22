<?php

declare(strict_types=1);

namespace App\Domain\Meaning;

use App\Domain\Memory\Kind;
use App\Domain\Memory\MemoryRef;

/**
 * A memory whose vector may be out of date: its search row changed since the vector was made (or it
 * has none yet). It holds what the vector is made of now, and the hash and model version of the
 * text the kept vector was made from (null when none is kept). `$change` names the change that
 * made it stale: a vector kept for it leaves the memory stale when it changed again meanwhile.
 * A memory gone, or deleted, has no kind (`$kind` null): its vector is to be removed.
 */
final readonly class StaleMemory
{
    /**
     * @param list<string> $aliases
     * @param array<string, mixed> $properties
     */
    public function __construct(
        public MemoryRef $memory,
        public int $change,
        public ?Kind $kind,
        public string $title,
        public array $aliases,
        public string $notes,
        public string $evidence,
        public array $properties,
        public ?string $keptHash,
        public ?string $keptModel,
    ) {
    }

    /** Whether the memory is gone or deleted: nothing to find it by. */
    public function isGone(): bool
    {
        return $this->kind === null;
    }
}
