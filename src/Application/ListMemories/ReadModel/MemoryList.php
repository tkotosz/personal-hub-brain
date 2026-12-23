<?php

declare(strict_types=1);

namespace App\Application\ListMemories\ReadModel;

use App\Domain\Memory\Id;
use App\Domain\Memory\Mind;
use RuntimeException;

/** A mind's memories, as ListMemories lists them. */
interface MemoryList
{
    /**
     * The memories the filters match, never a deleted one, at most `$first`, in the order asked; alike
     * in it, the latest recorded, then the higher id first. The page goes on after the memory `$after`
     * (from the start when none), which may have been deleted since; an id of no memory of that mind
     * has none after it.
     *
     * @param array<string, float> $scores of the mind's memories that have votes, by their id
     * @param non-empty-list<Mind> $reached the minds whose links are counted
     * @param positive-int $first
     * @throws RuntimeException the store is down
     */
    public function page(
        ListFilters $filters,
        ListOrder $order,
        array $scores,
        array $reached,
        int $first,
        ?Id $after,
    ): MemoryPage;
}
