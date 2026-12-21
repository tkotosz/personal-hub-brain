<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ImportFilterRules\Data\FilterRulesImported;
use App\Application\Shared\Data\FilterRuleChanged;
use App\Application\Shared\Error\RuleExists;
use App\Domain\Intake\FilterRule;
use App\Domain\Intake\FilterRules;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use LogicException;
use Webmozart\Assert\Assert;

/** What the filter rules' features share: the rules the store keeps, who made them, and how many held proposals a change decided. */
final class FilterRulesContext implements Context
{
    public function __construct(private readonly FilterRules $rules, private readonly LastResult $lastResult)
    {
    }

    #[Then('/^the filter rules are: (.+)$/')]
    public function theFilterRulesAre(string $described): void
    {
        $kept = array_map(static fn (FilterRule $rule): string => $rule->describe(), $this->rules->all());
        Assert::same(implode('; ', $kept) === '' ? 'none' : implode('; ', $kept), $described);
    }

    #[Then('/^the filter rule "(.+)" was made by (\w+) at "([^"]+)" because "(.+)"$/')]
    public function theFilterRuleWasMade(string $described, string $maker, string $at, string $reason): void
    {
        $rule = $this->rule($described);
        Assert::same($rule->madeBy->value, $maker);
        Assert::same($rule->madeAt->format('Y-m-d\TH:i:s\Z'), $at);
        Assert::same($rule->reason, $reason);
    }

    #[Then('/^it settled (\d+) held proposals?$/')]
    public function itSettled(int $count): void
    {
        $result = $this->lastResult->value;
        Assert::true(
            $result instanceof FilterRuleChanged || $result instanceof FilterRulesImported,
            'Not a change of rules: ' . get_debug_type($result),
        );
        Assert::same($result->settled, $count);
    }

    #[Then('it is refused: the filter rule :described exists already')]
    public function itIsRefusedAsExisting(string $described): void
    {
        $refusal = $this->lastResult->value;
        Assert::isInstanceOf($refusal, RuleExists::class, 'Not refused as existing: ' . print_r($refusal, true));
        Assert::same($refusal->existing->describe(), $described);
    }

    private function rule(string $described): FilterRule
    {
        foreach ($this->rules->all() as $rule) {
            if ($rule->describe() === $described) {
                return $rule;
            }
        }

        throw new LogicException("No filter rule \"{$described}\"");
    }
}
