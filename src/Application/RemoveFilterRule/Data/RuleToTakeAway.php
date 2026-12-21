<?php

declare(strict_types=1);

namespace App\Application\RemoveFilterRule\Data;

use App\Application\Shared\Data\By;
use App\Domain\Intake\FilterRule;

/** A rule found, to be removed as an action of whoever asked. */
final readonly class RuleToTakeAway
{
    public function __construct(public By $by, public FilterRule $rule)
    {
    }
}
