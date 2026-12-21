<?php

declare(strict_types=1);

namespace App\Application\RemoveAlias\Data;

use App\Application\Shared\Data\By;

/** An alias (`owner/<id>`) to remove. */
final readonly class AliasToRemove
{
    public function __construct(public By $by, public string $alias)
    {
    }
}
