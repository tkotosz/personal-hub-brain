<?php

declare(strict_types=1);

namespace App\Application\AnswerProposal\Error;

use Turnout\Pipeline\DomainError;

/** The answer can't be remembered as a filter rule: why (not a mail with a sender, not keep or forget, the subject is not in the mail's). */
final readonly class CantRemember implements DomainError
{
    public function __construct(public string $reason)
    {
    }
}
