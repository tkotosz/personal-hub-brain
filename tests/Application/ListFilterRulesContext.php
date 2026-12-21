<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ListFilterRules\Data\FilterRuleList;
use App\Application\ListFilterRules\Data\FilterRulesToList;
use App\Application\ListFilterRules\ListFilterRules;
use App\Domain\Intake\FilterRule;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of ListFilterRules (features/list_filter_rules.feature). */
final class ListFilterRulesContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner lists the filter rules')]
    public function theOwnerListsTheRules(): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(ListFilterRules::class, new FilterRulesToList(null)));
    }

    #[When('the owner lists the filter rules of :service')]
    public function theOwnerListsTheRulesOf(string $service): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(ListFilterRules::class, new FilterRulesToList($service)));
    }

    #[Then('/^the listed filter rules are: (.+)$/')]
    public function theListedRulesAre(string $described): void
    {
        $list = $this->lastResult->value;
        Assert::isInstanceOf($list, FilterRuleList::class, print_r($list, true));
        $listed = array_map(static fn (FilterRule $rule): string => $rule->describe(), $list->rules);
        Assert::same($listed === [] ? 'none' : implode('; ', $listed), $described);
    }
}
