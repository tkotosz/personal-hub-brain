<?php

declare(strict_types=1);

namespace App\Application\AnswerProposal;

use App\Application\AnswerProposal\Component\Answer;
use App\Application\AnswerProposal\Data\Answered;
use App\Application\AnswerProposal\Data\ProposalAnswer;
use App\Application\AnswerProposal\Error\CantRemember;
use App\Application\AnswerProposal\Error\NoSuchChoice;
use App\Application\AnswerProposal\Error\NotHeld;
use App\Application\Shared\Error\NotFound;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * A held proposal is answered: the choice picked becomes its decision and is carried out, an action
 * by the one who answered. A mail answered keep or forget may be remembered too, as a filter rule.
 */
final readonly class AnswerProposal
{
    /**
     * @return Pipeline<
     *     ProposalAnswer,
     *     Answered,
     *     InvalidValue|NotFound|NotHeld|NoSuchChoice|CantRemember|BrokenPipe
     * >
     */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ProposalAnswer::class, 'Answer a proposal')
            ->pipe(Answer::class);
    }
}
