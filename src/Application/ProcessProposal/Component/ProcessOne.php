<?php

declare(strict_types=1);

namespace App\Application\ProcessProposal\Component;

use App\Application\Intake\Intake;
use App\Application\Intake\IntakeRun;
use App\Application\ProcessProposal\Data\ProposalToProcess;
use App\Domain\Intake\Candidates;
use App\Domain\Intake\CandidateState;
use RuntimeException;

/**
 * The proposal's candidate decided and carried out, when it is still waiting: one decided already
 * (the event came twice, or a pass over the waiting ones took it first) is left as it is. Up to a
 * hundred old forgotten mails are reduced to their reference after it.
 */
final readonly class ProcessOne
{
    public function __construct(private Candidates $candidates, private Intake $intake)
    {
    }

    /** @throws RuntimeException a store is down */
    public function __invoke(ProposalToProcess $proposal): IntakeRun
    {
        $candidate = $this->candidates->byProposalId($proposal->proposalId);
        $run = new IntakeRun();
        if ($candidate !== null && $candidate->state === CandidateState::Waiting) {
            $run = $run->counted($this->intake->decide($candidate));
        }
        $this->intake->emptyForgottenMail(100);

        return $run;
    }
}
