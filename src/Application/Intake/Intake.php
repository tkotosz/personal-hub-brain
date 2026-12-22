<?php

declare(strict_types=1);

namespace App\Application\Intake;

use App\Application\Shared\Data\By;
use App\Domain\Intake\Atomically;
use App\Domain\Intake\Candidate;
use App\Domain\Intake\Candidates;
use App\Domain\Intake\CandidateState;
use App\Domain\Intake\Decision;
use App\Domain\Intake\HeldPosition;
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

    /** How many held candidates a rule's settling reads at a time. */
    public const int SETTLE_PAGE = 1000;

    public function __construct(
        private Candidates $candidates,
        private Classifiers $classifiers,
        private Handlers $handlers,
        private ClockInterface $clock,
        private Atomically $atomically,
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
     * One waiting candidate decided and carried out, and its older held ones settled. A candidate
     * of a record that has a newer proposal held or decided already is itself forgotten as
     * superseded: the older proposal never replaces the newer. Given as it is stored afterwards
     * (when another decision took it first, as that left it).
     *
     * @throws RuntimeException a store is down
     */
    public function decide(Candidate $candidate): Candidate
    {
        $newer = $this->candidates->newerOf($candidate);
        if ($newer !== null) {
            return $this->carryOutOrCurrent($candidate, self::superseded($newer));
        }
        $this->supersedeHeldOf($candidate);

        return $this->carryOutOrCurrent($candidate, $this->classifiers->decide($candidate));
    }

    /**
     * The held candidates of a service, a page at a time, classified again (a rule added since may
     * decide them): those now decided otherwise than held are carried out and counted; the rest
     * stay held as they are. A candidate answered meanwhile is left as it is.
     *
     * @param positive-int $page how many are read at a time
     * @throws RuntimeException a store is down
     */
    public function settleHeld(string $service, int $page): IntakeRun
    {
        $run = new IntakeRun();
        $after = null;
        while (true) {
            $held = $this->candidates->held($service, $after, $page);
            foreach ($held as $candidate) {
                $decision = $this->classifiers->decide($candidate);
                if ($decision->outcome === Outcome::Hold) {
                    continue;
                }
                $carried = $this->carryOut($candidate, $decision, IntakeBy::of($candidate, $decision));
                if ($carried !== null) {
                    $run = $run->counted($carried);
                }
            }
            if (count($held) < $page) {
                break;
            }
            $after = HeldPosition::of($held[array_key_last($held)]);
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
     * The decision carried out (a hold: held) as one action by `$by`, and the candidate kept as it
     * ended, in one transaction, and only when the candidate is still in the state it was read in:
     * one that changed meanwhile is left alone and nothing is written.
     *
     * @return Candidate|null the candidate as kept; null when it changed meanwhile
     * @throws RuntimeException the candidates' store is down
     */
    public function carryOut(Candidate $candidate, Decision $decision, By $by): ?Candidate
    {
        return $this->atomically->run(function () use ($candidate, $decision, $by): ?Candidate {
            if (!$this->candidates->claim($candidate)) {
                return null;
            }
            $after = $decision->outcome === Outcome::Hold
                ? $candidate->held($decision, $this->clock->now())
                : $this->handled($candidate, $decision, $by);
            $this->candidates->save($after);

            return $after;
        });
    }

    /** The candidate after its decision is carried out, or failed (what the handler wrote is undone alone). */
    private function handled(Candidate $candidate, Decision $decision, By $by): Candidate
    {
        try {
            $handled = $this->atomically->run(
                fn (): Handled => $this->handlers->of($decision->outcome)->act($candidate, $decision, $by),
            );

            return $candidate->decided($decision, $this->clock->now(), $handled->action, $handled->memory);
        } catch (Throwable $e) {
            $error = $e->getMessage() === '' ? $e::class : $e->getMessage();

            return $candidate->failed($decision, $this->clock->now(), $error);
        }
    }

    /** @throws RuntimeException */
    private function carryOutOrCurrent(Candidate $candidate, Decision $decision): Candidate
    {
        return $this->carryOut($candidate, $decision, IntakeBy::of($candidate, $decision))
            ?? $this->candidates->byProposalId($candidate->proposalId)
            ?? $candidate;
    }

    private static function superseded(Candidate $newer): Decision
    {
        return Decision::forget(["superseded by the newer proposal {$newer->proposalId}"]);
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

    /** The older held candidates of the record forgotten; the newer ones are not touched. @throws RuntimeException */
    private function supersedeHeldOf(Candidate $newer): void
    {
        foreach ($this->candidates->heldOf($newer->service, $newer->recordId) as $held) {
            if ($held->arrivedBefore($newer)) {
                $decision = self::superseded($newer);
                $this->carryOut($held, $decision, IntakeBy::of($held, $decision));
            }
        }
    }
}
