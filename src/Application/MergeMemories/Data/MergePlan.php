<?php

declare(strict_types=1);

namespace App\Application\MergeMemories\Data;

use App\Application\Shared\Data\By;
use App\Domain\ChangeLog\RowChange;

/** The merge's row changes, to record as one action (or only to say, for a preview), and what they do. */
final readonly class MergePlan
{
    /** @param non-empty-list<RowChange> $changes */
    public function __construct(
        public By $by,
        public string $reason,
        public array $changes,
        public MergeSummary $summary,
        public bool $preview,
    ) {
    }
}
