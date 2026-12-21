<?php

declare(strict_types=1);

namespace App\Application\Shared\Data;

use App\Domain\Memory\Memory;

/** A memory to add (no `before`) or to change, as it will be after. */
final readonly class MemoryToRecord
{
    public function __construct(public By $by, public string $reason, public ?Memory $before, public Memory $after)
    {
    }
}
