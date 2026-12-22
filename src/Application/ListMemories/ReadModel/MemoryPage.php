<?php

declare(strict_types=1);

namespace App\Application\ListMemories\ReadModel;

use App\Domain\Memory\Memory;

/** A page of memories, the latest first, whether more follow it, and how many the filters match in all. */
final readonly class MemoryPage
{
    /** @param list<Memory> $memories */
    public function __construct(public array $memories, public bool $hasNextPage, public int $total)
    {
    }
}
