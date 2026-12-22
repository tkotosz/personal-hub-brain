<?php

declare(strict_types=1);

namespace App\Application\FindByAddress\Component;

use App\Application\FindByAddress\Data\WhichAddress;
use App\Application\GetMemory\Data\WhichMemory;
use App\Application\Shared\Error\NotFound;
use App\Domain\Memory\MemoryStore;
use RuntimeException;

/** The memory whose reference has exactly this address (spaces around it aside), in the minds
 * the reader reaches: the owner's before an agent's. */
final readonly class MemoryAt
{
    public function __construct(private MemoryStore $store)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(WhichAddress $which): WhichMemory|NotFound
    {
        $reference = $this->store->referenceAt(trim($which->address), $which->reader->minds());

        return $reference === null
            ? new NotFound('reference', $which->address)
            : new WhichMemory($which->reader, $reference->memory()->asString());
    }
}
