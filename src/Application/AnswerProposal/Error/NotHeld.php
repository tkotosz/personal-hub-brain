<?php

declare(strict_types=1);

namespace App\Application\AnswerProposal\Error;

use App\Domain\Intake\CandidateState;
use Turnout\Pipeline\DomainError;

/** The proposal is not waiting for an answer: waiting for the intake, decided or failed. */
final readonly class NotHeld implements DomainError
{
    public function __construct(public string $proposalId, public CandidateState $state)
    {
    }
}
