<?php

declare(strict_types=1);

namespace App\Application\DryRunProposal\Component;

use App\Application\Intake\Intake;
use App\Domain\Intake\Candidate;
use App\Domain\Intake\Decision;
use RuntimeException;

/** What the intake would decide for the candidate now; nothing is written. */
final readonly class Classify
{
    public function __construct(private Intake $intake)
    {
    }

    /** @throws RuntimeException a store is down */
    public function __invoke(Candidate $candidate): Decision
    {
        return $this->intake->classify($candidate);
    }
}
