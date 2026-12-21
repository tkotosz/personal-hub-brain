<?php

declare(strict_types=1);

namespace App\Application\AnswerProposal;

use App\Application\Shared\Data\By;
use App\Domain\Intake\Candidate;
use App\Domain\Intake\RememberBy;

/** Remembers nothing: no rule is added, nothing is settled. */
final readonly class NoRemembering implements RememberAnswer
{
    public function remember(
        Candidate $candidate,
        bool $keep,
        RememberBy $by,
        ?string $subject,
        By $caller,
    ): Remembered {
        return new Remembered(null, 0);
    }
}
