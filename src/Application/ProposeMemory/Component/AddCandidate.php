<?php

declare(strict_types=1);

namespace App\Application\ProposeMemory\Component;

use App\Application\ProposeMemory\Error\ProposalIdTaken;
use App\Domain\Intake\Candidate;
use App\Domain\Intake\Candidates;
use RuntimeException;

/**
 * The candidate kept and announced (`brain.proposal.received`), or, when its proposal id is held
 * already, the candidate that holds it: the same contents are a retry and give the first receipt,
 * other contents are refused. Nothing is recorded for a retry.
 */
final readonly class AddCandidate
{
    public function __construct(private Candidates $candidates)
    {
    }

    /** @throws RuntimeException the inbox is down */
    public function __invoke(Candidate $candidate): Candidate|ProposalIdTaken
    {
        $existing = $this->candidates->add($candidate);
        if ($existing === null) {
            return $candidate;
        }

        return $existing->payloadHash === $candidate->payloadHash
            ? $existing
            : new ProposalIdTaken($candidate->proposalId);
    }
}
