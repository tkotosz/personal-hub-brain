<?php

declare(strict_types=1);

namespace App\Application\Intake;

use App\Application\Shared\Data\By;
use App\Domain\Intake\Candidate;
use App\Domain\Intake\Decision;
use Throwable;

/**
 * Carries out one outcome of the intake's second phase: the only part of the intake that writes
 * to the memory store. Each write is one action of the change log, made by whoever it is given: the
 * system for what the intake decides, the one who answered for a held candidate.
 */
interface Handler
{
    /** @throws Throwable it could not be carried out: the candidate fails, with why */
    public function act(Candidate $candidate, Decision $decision, By $by): Handled;
}
