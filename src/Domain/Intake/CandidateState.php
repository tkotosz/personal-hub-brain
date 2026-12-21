<?php

declare(strict_types=1);

namespace App\Domain\Intake;

/**
 * Where a candidate is: waiting for the intake, decided (and carried out), held for an answer
 * (the review pile), or failed while carrying out its decision (with the error).
 */
enum CandidateState: string
{
    case Waiting = 'waiting';
    case Decided = 'decided';
    case Held = 'held';
    case Failed = 'failed';
}
