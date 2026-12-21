<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Domain\Intake\CandidateState;
use App\Infrastructure\Memory\InMemoryCandidates;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Webmozart\Assert\Assert;

/** What the features that read or try proposals share: where a proposal stands, or that there is none. */
final class ProposalStateContext implements Context
{
    public function __construct(private readonly InMemoryCandidates $candidates)
    {
    }

    #[Then('nothing was proposed as :proposalId')]
    public function nothingWasProposedAs(string $proposalId): void
    {
        Assert::null($this->candidates->byProposalId($proposalId), "{$proposalId} was proposed");
    }

    #[Then('the proposal :proposalId is still held')]
    public function theProposalIsStillHeld(string $proposalId): void
    {
        Assert::same($this->candidates->byProposalId($proposalId)?->state, CandidateState::Held);
    }
}
