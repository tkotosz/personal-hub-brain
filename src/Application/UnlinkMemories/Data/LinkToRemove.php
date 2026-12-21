<?php

declare(strict_types=1);

namespace App\Application\UnlinkMemories\Data;

use App\Application\Shared\Data\By;

/** A link (`owner/<id>`) to remove. */
final readonly class LinkToRemove
{
    public function __construct(public By $by, public string $link)
    {
    }
}
