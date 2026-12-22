<?php

declare(strict_types=1);

namespace App\Application\RemoveGuidance\Data;

use App\Application\Shared\Data\By;

/** The memory (`owner/<id>`) that is to guide the agents no longer. */
final readonly class GuidanceToRemove
{
    public function __construct(public By $by, public string $memory)
    {
    }
}
