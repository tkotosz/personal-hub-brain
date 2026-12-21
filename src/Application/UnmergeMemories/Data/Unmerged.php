<?php

declare(strict_types=1);

namespace App\Application\UnmergeMemories\Data;

use App\Domain\Memory\Id;
use App\Domain\Memory\MemoryRef;

/** The merge taken back: the memory kept, the memory back, and the action that did it. */
final readonly class Unmerged
{
    public function __construct(public Id $merge, public MemoryRef $kept, public MemoryRef $back, public Id $action)
    {
    }
}
