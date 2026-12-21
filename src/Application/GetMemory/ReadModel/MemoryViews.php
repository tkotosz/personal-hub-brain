<?php

declare(strict_types=1);

namespace App\Application\GetMemory\ReadModel;

use App\Domain\Memory\MemoryRef;
use RuntimeException;

/** Memories as GetMemory shows them, read from the memory store's tables. */
interface MemoryViews
{
    /**
     * The memory with everything it has, deleted or not; null when there is none.
     *
     * @throws RuntimeException the store is down
     */
    public function view(MemoryRef $memory): ?MemoryView;
}
