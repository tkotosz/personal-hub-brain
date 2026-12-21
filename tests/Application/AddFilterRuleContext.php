<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AddFilterRule\AddFilterRule;
use App\Application\AddFilterRule\Data\FilterRuleToAdd;
use App\Application\Shared\Data\By;
use App\Domain\Memory\Maker;
use Behat\Behat\Context\Context;
use Behat\Step\When;
use Turnout\Pipelines;

/** The steps of AddFilterRule (features/add_filter_rule.feature). */
final class AddFilterRuleContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly Run $run)
    {
    }

    #[When('/^(the owner|Claude) adds the rule "([^"]*)" to (keep|forget) mail from "([^"]*)"$/')]
    public function addsARuleBySender(string $who, string $reason, string $action, string $sender): void
    {
        $this->add($who, 'mail', $sender, null, $action, $reason);
    }

    #[When(
        '/^(the owner|Claude) adds the rule "([^"]*)" to (keep|forget) mail from "([^"]*)"'
        . ' with "([^"]*)" in the subject$/',
    )]
    public function addsARuleBySenderAndSubject(
        string $who,
        string $reason,
        string $action,
        string $sender,
        string $subject,
    ): void {
        $this->add($who, 'mail', $sender, $subject, $action, $reason);
    }

    #[When('/^(the owner|Claude) adds the rule "([^"]*)" to (keep|forget) mail with "([^"]*)" in the subject$/')]
    public function addsARuleBySubject(string $who, string $reason, string $action, string $subject): void
    {
        $this->add($who, 'mail', null, $subject, $action, $reason);
    }

    #[When('/^(the owner|Claude) adds the rule "([^"]*)" to (keep|forget) topics from "([^"]*)"$/')]
    public function addsARuleForAService(string $who, string $reason, string $action, string $service): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(AddFilterRule::class, new FilterRuleToAdd(
            self::by($who),
            $service,
            'topic',
            null,
            null,
            $action === 'keep',
            $reason,
        )));
    }

    private function add(
        string $who,
        string $service,
        ?string $sender,
        ?string $subject,
        string $action,
        string $reason,
    ): void {
        ($this->run)(fn (): mixed => $this->pipelines->run(AddFilterRule::class, new FilterRuleToAdd(
            self::by($who),
            $service,
            'mail',
            $sender,
            $subject,
            $action === 'keep',
            $reason,
        )));
    }

    private static function by(string $who): By
    {
        return new By($who === 'Claude' ? Maker::Claude : Maker::Owner);
    }
}
