<?php

declare(strict_types=1);

namespace App\Application\RemoveReference\Data;

use App\Application\Shared\Data\By;

/** A reference (`owner/<id>`) to remove. */
final readonly class ReferenceToRemove
{
    public function __construct(public By $by, public string $reference)
    {
    }
}
