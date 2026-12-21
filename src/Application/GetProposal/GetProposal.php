<?php

declare(strict_types=1);

namespace App\Application\GetProposal;

use App\Application\GetProposal\Component\FindCandidate;
use App\Application\GetProposal\Data\WhichProposal;
use App\Application\Shared\Error\NotFound;
use App\Domain\Intake\Candidate;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** A proposal's receipt: where it stands, and what was decided. */
final readonly class GetProposal
{
    /** @return Pipeline<WhichProposal, Candidate, NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(WhichProposal::class, 'Get a proposal')
            ->pipe(FindCandidate::class);
    }
}
