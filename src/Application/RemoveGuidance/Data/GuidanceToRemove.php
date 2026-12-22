<?php

declare(strict_types=1);

namespace App\Application\RemoveGuidance\Data;

use App\Application\Shared\Data\By;

/** The memory (`claude/<id>`) that is to guide Claude no longer. */
final readonly class GuidanceToRemove
{
    public function __construct(public By $by, public string $memory)
    {
    }
}
