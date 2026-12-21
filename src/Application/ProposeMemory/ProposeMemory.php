<?php

declare(strict_types=1);

namespace App\Application\ProposeMemory;

use App\Application\ProposeMemory\Component\AddCandidate;
use App\Application\ProposeMemory\Component\MakeCandidate;
use App\Application\ProposeMemory\Data\MemoryProposal;
use App\Application\ProposeMemory\Error\ProposalIdTaken;
use App\Domain\Intake\Candidate;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * A hub service proposes one of its records as a memory: the proposal checked, then kept as a
 * waiting candidate with its event. The candidate is the receipt; the same proposal again gives the
 * same receipt.
 */
final readonly class ProposeMemory
{
    /** @return Pipeline<MemoryProposal, Candidate, InvalidValue|ProposalIdTaken|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(MemoryProposal::class, 'Propose a memory')
            ->pipe(MakeCandidate::class)
            ->pipe(AddCandidate::class);
    }
}
