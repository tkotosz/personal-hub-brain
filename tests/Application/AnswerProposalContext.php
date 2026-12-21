<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AnswerProposal\AnswerProposal;
use App\Application\AnswerProposal\Data\Answered;
use App\Application\AnswerProposal\Data\ProposalAnswer;
use App\Application\AnswerProposal\Error\CantRemember;
use App\Application\AnswerProposal\Error\NoSuchChoice;
use App\Application\AnswerProposal\Error\NotHeld;
use App\Application\Shared\Data\By;
use App\Domain\Memory\Maker;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of AnswerProposal (features/answer_proposal.feature). */
final class AnswerProposalContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('/^(the owner|Claude|automations) answers the proposal "([^"]+)" with the choice (-?\d+)'
        . '(?:, remembering the (sender|domain))?(?:,? for subjects holding "([^"]*)")?$/')]
    public function answers(
        string $who,
        string $proposalId,
        string $choice,
        string $remember = '',
        string $subject = '',
    ): void {
        $maker = match ($who) {
            'Claude' => Maker::Claude,
            'automations' => Maker::Automations,
            default => Maker::Owner,
        };
        ($this->run)(fn (): mixed => $this->pipelines->run(AnswerProposal::class, new ProposalAnswer(
            new By($maker),
            $proposalId,
            (int) $choice,
            $remember === '' ? null : $remember,
            $subject === '' ? null : $subject,
        )));
    }

    #[Then('/^the answer says the proposal "([^"]+)" is decided (\w+)$/')]
    public function theAnswerSaysDecided(string $proposalId, string $outcome): void
    {
        $answered = $this->answered();
        Assert::same($answered->candidate->proposalId, $proposalId);
        Assert::same($answered->candidate->state->value, 'decided');
        Assert::same($answered->candidate->decision?->outcome->value, $outcome);
    }

    #[Then('the answer remembers a rule and settled :count')]
    public function theAnswerRemembersARule(int $count): void
    {
        $answered = $this->answered();
        Assert::notNull($answered->rule);
        Assert::same($answered->settled, $count);
    }

    #[Then('the answer remembers no rule and settled :count')]
    public function theAnswerRemembersNoRule(int $count): void
    {
        $answered = $this->answered();
        Assert::null($answered->rule);
        Assert::same($answered->settled, $count);
    }

    #[Then('/^it is refused: the proposal "([^"]+)" is not held, it is (\w+)$/')]
    public function itIsRefusedAsNotHeld(string $proposalId, string $state): void
    {
        $refusal = $this->lastResult->value;
        Assert::isInstanceOf($refusal, NotHeld::class, 'Not refused as not held: ' . print_r($refusal, true));
        Assert::same($refusal->proposalId, $proposalId);
        Assert::same($refusal->state->value, $state);
    }

    #[Then('/^it is refused: the proposal has no choice (-?\d+), it has (\d+)$/')]
    public function itIsRefusedForTheChoice(string $choice, string $count): void
    {
        $refusal = $this->lastResult->value;
        Assert::isInstanceOf($refusal, NoSuchChoice::class, 'Not refused for the choice: ' . print_r($refusal, true));
        Assert::same($refusal->choice, (int) $choice);
        Assert::same($refusal->choices, (int) $count);
    }

    #[Then('/^it is refused: the answer can\'t be remembered: (.+)$/')]
    public function itIsRefusedAsCantRemember(string $reason): void
    {
        $refusal = $this->lastResult->value;
        Assert::isInstanceOf($refusal, CantRemember::class, 'Not refused to remember: ' . print_r($refusal, true));
        Assert::startsWith($refusal->reason, $reason);
    }

    private function answered(): Answered
    {
        Assert::isInstanceOf($this->lastResult->value, Answered::class, print_r($this->lastResult->value, true));

        return $this->lastResult->value;
    }
}
