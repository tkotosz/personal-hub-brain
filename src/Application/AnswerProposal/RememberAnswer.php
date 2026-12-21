<?php

declare(strict_types=1);

namespace App\Application\AnswerProposal;

use App\Application\Shared\Data\By;
use App\Domain\Intake\Candidate;
use App\Domain\Intake\RememberBy;
use RuntimeException;

/**
 * Remembers an answer as a filter rule: the held mail's sender (or domain), maybe narrowed by a part
 * of the subject, kept or forgotten from now on; the other held proposals the rule decides are
 * settled. The answer has been checked already (a mail with a sender, answered keep or forget).
 */
interface RememberAnswer
{
    /** @throws RuntimeException a store is down */
    public function remember(
        Candidate $candidate,
        bool $keep,
        RememberBy $by,
        ?string $subject,
        By $caller,
    ): Remembered;
}
