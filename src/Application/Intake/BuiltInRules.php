<?php

declare(strict_types=1);

namespace App\Application\Intake;

use App\Domain\Intake\Candidate;
use App\Domain\Intake\Decision;
use App\Domain\Memory\Kind;

/** The rules the code itself has: every activity the activities service sends is kept. */
final readonly class BuiltInRules implements Classifier
{
    public function classify(Candidate $candidate): ?Decision
    {
        return $candidate->service === 'activities' && $candidate->message->kind === Kind::Activity
            ? Decision::keep(['every activity is kept'])
            : null;
    }
}
