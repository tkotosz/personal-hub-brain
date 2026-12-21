<?php

declare(strict_types=1);

namespace App\Application\Intake;

use App\Domain\Intake\Candidate;
use App\Domain\Intake\Decision;
use RuntimeException;

/** One check of the intake's first phase: it decides about a candidate, or passes it on (null). It writes nothing. */
interface Classifier
{
    /** @throws RuntimeException a store it reads is down */
    public function classify(Candidate $candidate): ?Decision;
}
