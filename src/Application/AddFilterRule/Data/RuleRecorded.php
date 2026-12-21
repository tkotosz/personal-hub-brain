<?php

declare(strict_types=1);

namespace App\Application\AddFilterRule\Data;

use App\Domain\Intake\FilterRule;
use App\Domain\Memory\Id;

/** A rule recorded, by that action. */
final readonly class RuleRecorded
{
    public function __construct(public FilterRule $rule, public Id $action)
    {
    }
}
