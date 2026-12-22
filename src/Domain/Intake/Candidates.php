<?php

declare(strict_types=1);

namespace App\Domain\Intake;

use App\Domain\Memory\Id;
use DateTimeImmutable;
use RuntimeException;

/**
 * The intake's inbox: candidates as hub services propose them, kept after they are decided. It can
 * be down, as a database can: that throws.
 */
interface Candidates
{
    /** @throws RuntimeException */
    public function nextId(): Id;

    /**
     * A candidate that arrived, waiting for the intake; in the same transaction
     * `brain.proposal.received` is announced (`Announcements::proposalReceived()`). A proposal id is kept
     * once: when a candidate holds it already, nothing is added or announced and that candidate is given.
     *
     * @return Candidate|null the candidate that already holds the proposal id; null when this one was added
     * @throws RuntimeException
     */
    public function add(Candidate $candidate): ?Candidate;

    /**
     * The candidate as it is now (decided, held, failed), its message too (a decided one no longer
     * carries its text).
     *
     * @throws RuntimeException
     */
    public function save(Candidate $candidate): void;

    /**
     * Whether the stored candidate is still in the state this one was read in. In a transaction the
     * stored candidate is locked until it ends, so what is decided next is decided once: another
     * decision of it waits, then finds it changed. Outside a transaction it is only the check.
     *
     * @throws RuntimeException
     */
    public function claim(Candidate $candidate): bool;

    /**
     * The newest candidate of the same record at the same service that arrived after this one and is
     * held or decided (a newer proposal that was settled already), if any.
     *
     * @throws RuntimeException
     */
    public function newerOf(Candidate $candidate): ?Candidate;

    /** @throws RuntimeException */
    public function byProposalId(string $proposalId): ?Candidate;

    /**
     * The candidates in that state, of that service when one is named, oldest first: the waiting
     * ones in the order they arrived; at most `$most`.
     *
     * @phpstan-impure
     * @return list<Candidate>
     * @throws RuntimeException
     */
    public function inState(CandidateState $state, ?string $service, int $most): array;

    /**
     * The review pile: the held candidates, of that service when one is named, oldest first, those
     * after that position when one is given; at most `$most`.
     *
     * @phpstan-impure
     * @return list<Candidate>
     * @throws RuntimeException
     */
    public function held(?string $service, ?HeldPosition $after, int $most): array;

    /**
     * How many candidates are held, of that service when one is named.
     *
     * @throws RuntimeException
     */
    public function countHeld(?string $service): int;

    /**
     * The held candidates of one record at its service, oldest first.
     *
     * @return list<Candidate>
     * @throws RuntimeException
     */
    public function heldOf(string $service, string $recordId): array;

    /**
     * The mail candidates forgotten (decided: forget) before this moment, that keep more than their
     * reference still, oldest decision first; at most `$most`.
     *
     * @phpstan-impure
     * @return list<Candidate>
     * @throws RuntimeException
     */
    public function forgottenMailBefore(DateTimeImmutable $before, int $most): array;
}
