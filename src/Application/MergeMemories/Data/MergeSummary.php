<?php

declare(strict_types=1);

namespace App\Application\MergeMemories\Data;

use App\Domain\Memory\MemoryRef;

/**
 * What a merge does: the memory kept and the one merged into it; how many notes, aliases and links
 * move, the references that move (their addresses), how many other memories now point at the kept
 * one; what is dropped instead of moved, and why; and the fields the kept memory fills from the
 * merged one.
 */
final readonly class MergeSummary
{
    /**
     * @param list<string> $references
     * @param list<string> $dropped
     * @param list<string> $filled
     */
    public function __construct(
        public MemoryRef $kept,
        public string $keptTitle,
        public MemoryRef $merged,
        public string $mergedTitle,
        public int $notes,
        public array $references,
        public int $aliases,
        public int $links,
        public int $pointing,
        public array $dropped,
        public array $filled,
    ) {
    }
}
