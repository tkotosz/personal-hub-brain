<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use RuntimeException;

/** Finding the memory a request names: by its `owner/<id>`, deleted or not, or only one that isn't deleted. */
final readonly class Memories
{
    public function __construct(private MemoryStore $store)
    {
    }

    /** @throws RuntimeException the store is down */
    public function any(string $ref, string $field = 'memory'): Memory|InvalidValue|NotFound
    {
        $memoryRef = MemoryRef::from($ref, $field);
        if ($memoryRef instanceof InvalidValue) {
            return $memoryRef;
        }

        return $this->store->memory($memoryRef) ?? new NotFound('memory', $ref);
    }

    /** @throws RuntimeException the store is down */
    public function live(string $ref, string $field = 'memory'): Memory|InvalidValue|NotFound|MemoryIsDeleted
    {
        $memory = $this->any($ref, $field);
        if ($memory instanceof Memory && $memory->isDeleted()) {
            return new MemoryIsDeleted($memory->ref);
        }

        return $memory;
    }
}
