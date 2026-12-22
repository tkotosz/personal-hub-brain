<?php

declare(strict_types=1);

namespace App\Application\ListMemories\ReadModel;

use App\Domain\Memory\Id;
use RuntimeException;

/** The owner's memories, as ListMemories lists them. */
interface MemoryList
{
    /**
     * The owner's memories the filters match, never a deleted one, at most `$first`: the one that
     * started latest first, those without a time last (a span leaves them out), alike the latest
     * recorded first. The page goes on after the memory `$after` (from the start when none), which
     * may have been deleted since; an id of no memory of the owner's has none after it.
     *
     * @param positive-int $first
     * @throws RuntimeException the store is down
     */
    public function page(ListFilters $filters, int $first, ?Id $after): MemoryPage;
}
