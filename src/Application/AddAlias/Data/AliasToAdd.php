<?php

declare(strict_types=1);

namespace App\Application\AddAlias\Data;

use App\Application\Shared\Data\By;

/** Another name for a memory (`owner/<id>`). */
final readonly class AliasToAdd
{
    public function __construct(public By $by, public string $memory, public string $alias)
    {
    }
}
