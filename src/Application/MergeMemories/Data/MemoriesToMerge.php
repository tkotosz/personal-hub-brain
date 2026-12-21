<?php

declare(strict_types=1);

namespace App\Application\MergeMemories\Data;

use App\Application\Shared\Data\By;

/**
 * Two memories to merge, by their `owner/<id>`: the one to keep and the one merged into it. A
 * preview only says what the merge would do.
 */
final readonly class MemoriesToMerge
{
    public function __construct(public By $by, public string $keep, public string $merge, public bool $preview)
    {
    }
}
