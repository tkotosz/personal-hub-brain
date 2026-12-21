<?php

declare(strict_types=1);

namespace App\Application\ListFilterRules\Component;

use App\Application\ListFilterRules\Data\FilterRuleList;
use App\Application\ListFilterRules\Data\FilterRulesToList;
use App\Domain\Intake\FilterRule;
use App\Domain\Intake\FilterRules;
use RuntimeException;

/** The rules, of the service when one is named, the newest first. */
final readonly class ReadRules
{
    public function __construct(private FilterRules $rules)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(FilterRulesToList $list): FilterRuleList
    {
        $rules = array_values(array_filter(
            $this->rules->all(),
            static fn (FilterRule $rule): bool => $list->service === null || $rule->service === $list->service,
        ));

        return new FilterRuleList(array_reverse($rules));
    }
}
