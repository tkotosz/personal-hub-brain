<?php

declare(strict_types=1);

namespace App\Application\CountOpening\Data;

use App\Application\Shared\Data\By;

/** The memory (`owner/<id>`) that was opened, and by whom. */
final readonly class MemoryOpened
{
    public function __construct(public By $by, public string $memory)
    {
    }
}
