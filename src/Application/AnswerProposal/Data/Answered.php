<?php

declare(strict_types=1);

namespace App\Application\AnswerProposal\Data;

use App\Domain\Intake\Candidate;
use App\Domain\Intake\FilterRule;

/** The proposal as the answer left it, the filter rule it remembered (if any) and how many other held proposals that rule settled. */
final readonly class Answered
{
    public function __construct(public Candidate $candidate, public ?FilterRule $rule, public int $settled)
    {
    }
}
