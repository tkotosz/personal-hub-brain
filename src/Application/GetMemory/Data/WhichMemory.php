<?php

declare(strict_types=1);

namespace App\Application\GetMemory\Data;

use App\Domain\Memory\Maker;

/** The memory to read, by its `owner/<id>`. */
final readonly class WhichMemory
{
    public function __construct(public Maker $reader, public string $memory)
    {
    }
}
