<?php

declare(strict_types=1);

namespace App\Application\RemoveFilterRule\Data;

use App\Application\Shared\Data\By;

/** A filter rule to remove, by its id. */
final readonly class FilterRuleToRemove
{
    public function __construct(public By $by, public string $id)
    {
    }
}
