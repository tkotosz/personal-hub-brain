<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Application\Shared\Data\By;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use RuntimeException;

/**
 * Finding the memory a request names: by its `owner/<id>`, deleted or not, or only one that isn't
 * deleted. One in a mind the caller doesn't reach is not found, as if there were none.
 */
final readonly class Memories
{
    public function __construct(private MemoryStore $store)
    {
    }

    /** @throws RuntimeException the store is down */
    public function any(By $by, string $ref, string $field = 'memory'): Memory|InvalidValue|NotFound
    {
        $memoryRef = MemoryRef::from($ref, $field);
        if ($memoryRef instanceof InvalidValue) {
            return $memoryRef;
        }
        $memory = $by->maker->reaches($memoryRef->mind) ? $this->store->memory($memoryRef) : null;

        return $memory ?? new NotFound('memory', $ref);
    }

    /** @throws RuntimeException the store is down */
    public function live(By $by, string $ref, string $field = 'memory'): Memory|InvalidValue|NotFound|MemoryIsDeleted
    {
        $memory = $this->any($by, $ref, $field);
        if ($memory instanceof Memory && $memory->isDeleted()) {
            return new MemoryIsDeleted($memory->ref);
        }

        return $memory;
    }
}
