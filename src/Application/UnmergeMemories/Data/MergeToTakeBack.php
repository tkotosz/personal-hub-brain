<?php

declare(strict_types=1);

namespace App\Application\UnmergeMemories\Data;

use App\Application\Shared\Data\By;

/** The merge to take back, by its action's id. */
final readonly class MergeToTakeBack
{
    public function __construct(public By $by, public string $merge)
    {
    }
}
