<?php

declare(strict_types=1);

namespace App\Application\AddFilterRule\Data;

use App\Application\Shared\Data\By;
use App\Domain\Intake\FilterRule;

/** A rule checked, to be recorded as an action of whoever adds it. */
final readonly class RuleToRecord
{
    public function __construct(public By $by, public FilterRule $rule)
    {
    }
}
