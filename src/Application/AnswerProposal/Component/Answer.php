<?php

declare(strict_types=1);

namespace App\Application\AnswerProposal\Component;

use App\Application\AnswerProposal\Data\Answered;
use App\Application\AnswerProposal\Data\ProposalAnswer;
use App\Application\AnswerProposal\Error\CantRemember;
use App\Application\AnswerProposal\Error\NoSuchChoice;
use App\Application\AnswerProposal\Error\NotHeld;
use App\Application\AnswerProposal\RememberAnswer;
use App\Application\AnswerProposal\Remembered;
use App\Application\Intake\Intake;
use App\Application\Shared\Data\By;
use App\Application\Shared\Error\NotFound;
use App\Domain\Intake\Candidate;
use App\Domain\Intake\Candidates;
use App\Domain\Intake\CandidateState;
use App\Domain\Intake\Decision;
use App\Domain\Intake\Outcome;
use App\Domain\Intake\RememberBy;
use App\Domain\Memory\InvalidValue;
use RuntimeException;

/**
 * The held proposal's chosen decision carried out by the intake, as one action by the one who
 * answered ("answered: <the choice's reasons>"). What to remember is checked before anything is
 * carried out and remembered after: the answered proposal is decided first, then the rule settles the others.
 */
final readonly class Answer
{
    public const int LONGEST_SUBJECT = 200;

    public function __construct(
        private Candidates $candidates,
        private Intake $intake,
        private RememberAnswer $remember,
    ) {
    }

    /** @throws RuntimeException a store is down */
    public function __invoke(ProposalAnswer $answer): Answered|InvalidValue|NotFound|NotHeld|NoSuchChoice|CantRemember
    {
        $remember = self::rememberBy($answer);
        if ($remember instanceof InvalidValue) {
            return $remember;
        }
        $candidate = $this->candidates->byProposalId($answer->proposalId);
        if ($candidate === null) {
            return new NotFound('proposal', $answer->proposalId);
        }
        if ($candidate->state !== CandidateState::Held || $candidate->decision === null) {
            return new NotHeld($answer->proposalId, $candidate->state);
        }
        $choices = $candidate->decision->choices;
        $choice = $choices[$answer->choice] ?? null;
        if ($choice === null) {
            return new NoSuchChoice($answer->choice, count($choices));
        }
        $subject = $answer->subject === null ? null : trim($answer->subject);
        if ($remember !== null) {
            $cant = self::cantRemember($candidate, $choice, $subject);
            if ($cant !== null) {
                return $cant;
            }
        }

        $by = new By(
            $answer->by->maker,
            $answer->by->context ?? "proposal {$candidate->proposalId}",
            'answered: ' . implode('; ', $choice->reasons),
        );
        $after = $this->intake->carryOut(
            $candidate,
            $choice->because("answered by {$answer->by->maker->value}"),
            $by,
        );
        if ($after === null) {
            // decided by someone else since it was read
            $now = $this->candidates->byProposalId($answer->proposalId);

            return $now === null
                ? new NotFound('proposal', $answer->proposalId)
                : new NotHeld($answer->proposalId, $now->state);
        }
        $remembered = $remember === null
            ? new Remembered(null, 0)
            : $this->remember->remember($after, $choice->outcome === Outcome::Keep, $remember, $subject, $answer->by);

        return new Answered($after, $remembered->rule, $remembered->settled);
    }

    private static function rememberBy(ProposalAnswer $answer): RememberBy|InvalidValue|null
    {
        if ($answer->subject !== null) {
            $subject = trim($answer->subject);
            if ($subject === '' || mb_strlen($subject) > self::LONGEST_SUBJECT) {
                return new InvalidValue('subject', 'is empty or longer than ' . self::LONGEST_SUBJECT . ' characters');
            }
        }
        if ($answer->remember === null) {
            return $answer->subject === null
                ? null
                : new InvalidValue('remember', 'is needed with a subject: sender or domain');
        }

        return RememberBy::tryFrom($answer->remember)
            ?? new InvalidValue('remember', "\"{$answer->remember}\" is not sender or domain");
    }

    private static function cantRemember(Candidate $candidate, Decision $choice, ?string $subject): ?CantRemember
    {
        $message = $candidate->message;
        if ($message->sender() === null) {
            return new CantRemember("only a mail's sender is remembered: this is a {$message->kind->value}"
                . " from {$candidate->service}, with no sender");
        }
        if ($choice->outcome !== Outcome::Keep && $choice->outcome !== Outcome::Forget) {
            return new CantRemember("only keep or forget is remembered, not {$choice->outcome->value}");
        }
        $mailSubject = $message->smallCopy['subject'] ?? null;
        $mailSubject = is_string($mailSubject) ? $mailSubject : $message->title;
        if ($subject !== null && mb_stripos($mailSubject, $subject) === false) {
            return new CantRemember("this mail's subject doesn't hold \"{$subject}\"");
        }

        return null;
    }
}
