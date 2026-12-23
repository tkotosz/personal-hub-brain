<?php

declare(strict_types=1);

namespace App\Application\ListMemories\ReadModel;

/** A page of memories in the order asked, whether more follow it, and how many the filters match in all. */
final readonly class MemoryPage
{
    /** @param list<ListedMemory> $memories */
    public function __construct(public array $memories, public bool $hasNextPage, public int $total)
    {
    }
}
