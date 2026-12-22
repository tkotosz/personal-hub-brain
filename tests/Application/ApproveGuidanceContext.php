<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ApproveGuidance\ApproveGuidance;
use App\Application\ApproveGuidance\Data\GuidanceToApprove;
use App\Application\ApproveGuidance\Error\TextChanged;
use App\Application\ApproveGuidance\Error\TooManyRules;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\ListedGuidance;
use App\Application\Shared\GuidanceTexts;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Moment;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of ApproveGuidance (features/approve_guidance.feature). */
final class ApproveGuidanceContext implements Context
{
    private string $read = '';

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly Named $named,
        private readonly Kept $kept,
        private readonly GuidanceTexts $texts,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('the owner has read what :name says')]
    public function theOwnerHasRead(string $name): void
    {
        $this->read = $this->texts->of($this->kept->memory($name))->digest();
    }

    #[When('/^(the owner|Claude|an automation|the brain) approves what "([^"]*)" says$/')]
    public function approves(string $who, string $name): void
    {
        $this->approve(match ($who) {
            'the owner' => Maker::Owner,
            'Claude' => Maker::Claude,
            'an automation' => Maker::Automations,
            default => Maker::System,
        }, $name, $this->texts->of($this->kept->memory($name))->digest());
    }

    #[When('the owner approves what they read of :name')]
    public function theOwnerApprovesWhatTheyRead(string $name): void
    {
        $this->approve(Maker::Owner, $name, $this->read);
    }

    #[Then(':name is in force since :at')]
    public function isInForceSince(string $name, string $at): void
    {
        $approved = $this->lastResult->value;
        Assert::isInstanceOf($approved, ListedGuidance::class, print_r($approved, true));
        Assert::same($approved->guidance->memory->asString(), $this->named->ref($name));
        Assert::notNull($approved->guidance->approvedAt);
        Assert::eq(Moment::read($at, 'at'), $approved->guidance->approvedAt);
    }

    #[Then('it is refused: :name says something else by now')]
    public function itSaysSomethingElse(string $name): void
    {
        $refusal = $this->lastResult->value;
        Assert::isInstanceOf($refusal, TextChanged::class, print_r($refusal, true));
        Assert::same($refusal->memory->asString(), $this->named->ref($name));
    }

    #[Then('/^it is refused: the rules would be (\d+) characters together, more than (\d+)$/')]
    public function thereAreTooManyRules(int $length, int $longest): void
    {
        $refusal = $this->lastResult->value;
        Assert::isInstanceOf($refusal, TooManyRules::class, print_r($refusal, true));
        Assert::same([$refusal->length, $refusal->longest], [$length, $longest]);
    }

    private function approve(Maker $maker, string $name, string $digest): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            ApproveGuidance::class,
            new GuidanceToApprove(new By($maker), $this->named->ref($name), $digest),
        ));
    }
}
