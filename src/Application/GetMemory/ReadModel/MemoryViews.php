<?php

declare(strict_types=1);

namespace App\Application\GetMemory\ReadModel;

use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\Mind;
use RuntimeException;

/** Memories as GetMemory shows them, read from the memory store's tables. */
interface MemoryViews
{
    /**
     * The memory with everything it has, deleted or not; null when there is none. What it points at,
     * is linked to or saw happen in a mind that is not one of these is left out.
     *
     * @param non-empty-list<Mind> $minds
     * @throws RuntimeException the store is down
     */
    public function view(MemoryRef $memory, array $minds): ?MemoryView;
}
