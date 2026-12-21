<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\RemoveFilterRule\Data\FilterRuleToRemove;
use App\Application\RemoveFilterRule\RemoveFilterRule;
use App\Application\Shared\Data\By;
use App\Domain\Intake\FilterRule;
use App\Domain\Intake\FilterRules;
use App\Domain\Memory\Maker;
use Behat\Behat\Context\Context;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of RemoveFilterRule (features/remove_filter_rule.feature). */
final class RemoveFilterRuleContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly FilterRules $rules,
    ) {
    }

    #[When('the owner removes the filter rule :described')]
    public function theOwnerRemovesTheRule(string $described): void
    {
        $found = array_values(array_filter(
            $this->rules->all(),
            static fn (FilterRule $rule): bool => $rule->describe() === $described,
        ));
        Assert::count($found, 1, "No filter rule \"{$described}\"");
        $this->remove($found[0]->id->asString());
    }

    #[When('the owner removes a filter rule that doesn\'t exist')]
    public function theOwnerRemovesNothing(): void
    {
        $this->remove('00000000-0000-7000-9000-999999999999');
    }

    private function remove(string $id): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            RemoveFilterRule::class,
            new FilterRuleToRemove(new By(Maker::Owner), $id),
        ));
    }
}
