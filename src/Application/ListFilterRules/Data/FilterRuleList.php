<?php

declare(strict_types=1);

namespace App\Application\ListFilterRules\Data;

use App\Domain\Intake\FilterRule;

/** Filter rules, the newest first. */
final readonly class FilterRuleList
{
    /** @param list<FilterRule> $rules */
    public function __construct(public array $rules)
    {
    }
}
