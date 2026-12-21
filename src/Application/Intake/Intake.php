<?php

declare(strict_types=1);

namespace App\Application\Intake;

use App\Application\Shared\Data\By;
use App\Domain\Intake\Candidate;
use App\Domain\Intake\Candidates;
use App\Domain\Intake\CandidateState;
use App\Domain\Intake\Decision;
use App\Domain\Intake\Outcome;
use Psr\Clock\ClockInterface;
use RuntimeException;
use Throwable;

/**
 * The intake: the one place that decides what happens to a candidate. It classifies (the
 * classifiers, in order; nothing written), then acts (the outcome's handler). A hold waits in the
 * review pile for an answer; a candidate whose decision can't be carried out fails, with why, and
 * the others go on. A newer candidate of a record settles its older held ones: they are forgotten
 * as superseded.
 */
final readonly class Intake
{
    /** How long a forgotten mail keeps its subject, sender and text. */
    public const int MAIL_KEPT_DAYS = 30;

    /** How many held candidates a new rule is tried on at most. */
    public const int MOST_HELD = 1000;

    public function __construct(
        private Candidates $candidates,
        private Classifiers $classifiers,
        private Handlers $handlers,
        private ClockInterface $clock,
    ) {
    }

    /**
     * The waiting candidates, oldest first, at most that many, each decided and carried out.
     *
     * @throws RuntimeException a store is down
     */
    public function process(int $most): IntakeRun
    {
        $run = new IntakeRun();
        foreach ($this->candidates->inState(CandidateState::Waiting, null, $most) as $candidate) {
            $run = $run->counted($this->decide($candidate));
        }

        return $run;
    }

    /**
     * One waiting candidate decided and carried out, and its older held ones settled.
     *
     * @throws RuntimeException a store is down
     */
    public function decide(Candidate $candidate): Candidate
    {
        $this->supersedeHeldOf($candidate);

        $decision = $this->classifiers->decide($candidate);

        return $this->carryOut($candidate, $decision, IntakeBy::of($candidate, $decision));
    }

    /**
     * The held candidates of a service, at most that many, classified again (a rule added since
     * may decide them): those now decided otherwise than held are carried out and counted; the
     * rest stay held as they are.
     *
     * @throws RuntimeException a store is down
     */
    public function settleHeld(string $service, int $most): IntakeRun
    {
        $run = new IntakeRun();
        foreach ($this->candidates->inState(CandidateState::Held, $service, $most) as $candidate) {
            $decision = $this->classifiers->decide($candidate);
            if ($decision->outcome !== Outcome::Hold) {
                $run = $run->counted($this->carryOut($candidate, $decision, IntakeBy::of($candidate, $decision)));
            }
        }

        return $run;
    }

    /**
     * What the intake would decide now, writing nothing.
     *
     * @throws RuntimeException
     */
    public function classify(Candidate $candidate): Decision
    {
        return $this->classifiers->decide($candidate);
    }

    /**
     * The decision carried out (a hold: held) as one action by `$by`, and the candidate kept as it ended.
     *
     * @throws RuntimeException the candidates' store is down
     */
    public function carryOut(Candidate $candidate, Decision $decision, By $by): Candidate
    {
        if ($decision->outcome === Outcome::Hold) {
            $after = $candidate->held($decision, $this->clock->now());
        } else {
            try {
                $handled = $this->handlers->of($decision->outcome)->act($candidate, $decision, $by);
                $after = $candidate->decided($decision, $this->clock->now(), $handled->action, $handled->memory);
            } catch (Throwable $e) {
                $error = $e->getMessage() === '' ? $e::class : $e->getMessage();
                $after = $candidate->failed($decision, $this->clock->now(), $error);
            }
        }
        $this->candidates->save($after);

        return $after;
    }

    /**
     * The mail forgotten more than 30 days ago reduced to its reference (its subject, sender and
     * small copy dropped), once each, at most that many.
     *
     * @return int how many were reduced
     * @throws RuntimeException the candidates' store is down
     */
    public function emptyForgottenMail(int $most): int
    {
        $before = $this->clock->now()->modify('-' . self::MAIL_KEPT_DAYS . ' days');
        $old = $this->candidates->forgottenMailBefore($before, $most);
        foreach ($old as $candidate) {
            $this->candidates->save($candidate->emptied());
        }

        return count($old);
    }

    /** @throws RuntimeException the candidates' store is down */
    private function supersedeHeldOf(Candidate $newer): void
    {
        foreach ($this->candidates->heldOf($newer->service, $newer->recordId) as $older) {
            if ($older->id->equals($newer->id)) {
                continue;
            }
            $this->candidates->save($older->decided(
                Decision::forget(["superseded by the newer proposal {$newer->proposalId}"]),
                $this->clock->now(),
                null,
                null,
            ));
        }
    }
}
