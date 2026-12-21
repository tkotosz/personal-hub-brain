<?php

declare(strict_types=1);

namespace App\Application\GetProposal\Component;

use App\Application\GetProposal\Data\WhichProposal;
use App\Application\Shared\Error\NotFound;
use App\Domain\Intake\Candidate;
use App\Domain\Intake\Candidates;
use RuntimeException;

/** The candidate a proposal id names. */
final readonly class FindCandidate
{
    public function __construct(private Candidates $candidates)
    {
    }

    /** @throws RuntimeException the inbox is down */
    public function __invoke(WhichProposal $which): Candidate|NotFound
    {
        return $this->candidates->byProposalId($which->proposalId) ?? new NotFound('proposal', $which->proposalId);
    }
}
