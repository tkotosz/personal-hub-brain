<?php

declare(strict_types=1);

namespace App\Application\AnswerProposal;

use App\Domain\Intake\FilterRule;

/** The filter rule an answer remembered (none: nothing was remembered) and how many other held proposals it settled. */
final readonly class Remembered
{
    public function __construct(public ?FilterRule $rule, public int $settled)
    {
    }
}
