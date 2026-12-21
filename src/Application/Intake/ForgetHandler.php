<?php

declare(strict_types=1);

namespace App\Application\Intake;

use App\Application\Shared\Data\By;
use App\Domain\Intake\Candidate;
use App\Domain\Intake\Decision;

/** Forget: nothing is stored. The record still lives at its service, and the candidate keeps why. */
final readonly class ForgetHandler implements Handler
{
    public function act(Candidate $candidate, Decision $decision, By $by): Handled
    {
        return new Handled(null, null);
    }
}
