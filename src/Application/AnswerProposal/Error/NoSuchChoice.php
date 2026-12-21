<?php

declare(strict_types=1);

namespace App\Application\AnswerProposal\Error;

use Turnout\Pipeline\DomainError;

/** The held proposal has no choice with that index: it has this many (indexes 0 to one less). */
final readonly class NoSuchChoice implements DomainError
{
    public function __construct(public int $choice, public int $choices)
    {
    }
}
