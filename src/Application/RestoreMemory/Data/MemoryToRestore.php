<?php

declare(strict_types=1);

namespace App\Application\RestoreMemory\Data;

use App\Application\Shared\Data\By;

/** A deleted memory to bring back, by its `owner/<id>`. */
final readonly class MemoryToRestore
{
    public function __construct(public By $by, public string $memory)
    {
    }
}
