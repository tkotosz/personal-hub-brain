<?php

declare(strict_types=1);

namespace App\Application\RemoveGuidance\Data;

use App\Domain\Memory\MemoryRef;

/** The memory that guides the agents no longer; it is kept as any other. */
final readonly class GuidanceRemoved
{
    public function __construct(public MemoryRef $memory)
    {
    }
}
