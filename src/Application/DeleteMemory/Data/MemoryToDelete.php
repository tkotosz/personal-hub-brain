<?php

declare(strict_types=1);

namespace App\Application\DeleteMemory\Data;

use App\Application\Shared\Data\By;

/** A memory to delete, by its `owner/<id>`. */
final readonly class MemoryToDelete
{
    public function __construct(public By $by, public string $memory)
    {
    }
}
