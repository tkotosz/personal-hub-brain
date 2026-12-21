<?php

declare(strict_types=1);

namespace App\Application\DryRunProposal;

use App\Application\DryRunProposal\Component\Classify;
use App\Application\ProposeMemory\Component\MakeCandidate;
use App\Application\ProposeMemory\Data\MemoryProposal;
use App\Domain\Intake\Decision;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * What the intake would decide for a proposal, the proposal checked exactly as ProposeMemory checks
 * it, then classified. Nothing is kept, announced or recorded.
 */
final readonly class DryRunProposal
{
    /** @return Pipeline<MemoryProposal, Decision, InvalidValue|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(MemoryProposal::class, 'Dry run a proposal')
            ->pipe(MakeCandidate::class)
            ->pipe(Classify::class);
    }
}
