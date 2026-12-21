<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ProcessProposal\Data\ProposalToProcess;
use App\Application\ProcessProposal\ProcessProposal;
use Behat\Behat\Context\Context;
use Behat\Step\When;
use Turnout\Pipelines;

/** The steps of ProcessProposal (features/process_proposal.feature): the intake for one received proposal. */
final class ProcessProposalContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly Run $run)
    {
    }

    #[When('the brain handles the received proposal :proposalId')]
    public function theBrainHandles(string $proposalId): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(ProcessProposal::class, new ProposalToProcess($proposalId)));
    }
}
