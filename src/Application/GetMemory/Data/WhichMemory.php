<?php

declare(strict_types=1);

namespace App\Application\GetMemory\Data;

/** The memory to read, by its `owner/<id>`. */
final readonly class WhichMemory
{
    public function __construct(public string $memory)
    {
    }
}
