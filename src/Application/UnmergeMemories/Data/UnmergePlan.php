<?php

declare(strict_types=1);

namespace App\Application\UnmergeMemories\Data;

use App\Application\Shared\Data\By;
use App\Domain\ChangeLog\RowChange;
use App\Domain\Memory\Id;
use App\Domain\Memory\MemoryRef;

/** The row changes that take a merge back, to record as one action. */
final readonly class UnmergePlan
{
    /** @param non-empty-list<RowChange> $changes */
    public function __construct(
        public By $by,
        public string $reason,
        public array $changes,
        public Id $merge,
        public MemoryRef $kept,
        public MemoryRef $back,
    ) {
    }
}
