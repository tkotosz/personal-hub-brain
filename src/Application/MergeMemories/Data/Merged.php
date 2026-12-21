<?php

declare(strict_types=1);

namespace App\Application\MergeMemories\Data;

use App\Domain\Memory\Id;

/** What the merge did, and its action (undone or unmerged by it); no action for a preview. */
final readonly class Merged
{
    public function __construct(public MergeSummary $summary, public ?Id $action)
    {
    }
}
