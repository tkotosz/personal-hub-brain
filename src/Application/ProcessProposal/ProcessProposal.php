<?php

declare(strict_types=1);

namespace App\Application\ProcessProposal;

use App\Application\Intake\IntakeRun;
use App\Application\ProcessProposal\Component\ProcessOne;
use App\Application\ProcessProposal\Data\ProposalToProcess;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The intake runs for one proposal's candidate, when its event arrives (`brain.proposal.received`). */
final readonly class ProcessProposal
{
    /** @return Pipeline<ProposalToProcess, IntakeRun, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ProposalToProcess::class, 'Process a proposal')
            ->pipe(ProcessOne::class);
    }
}
