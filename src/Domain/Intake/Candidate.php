<?php

declare(strict_types=1);

namespace App\Domain\Intake;

use App\Domain\Memory\Id;
use App\Domain\Memory\Mind;
use DateTimeImmutable;

/**
 * A candidate memory a hub service proposed: its proposal id (stable across retries), from which
 * service and record, the proposal as kept, a hash of its contents (to tell a retry from the same
 * id with other contents), when it arrived, where it is, and once decided: the decision, when, the
 * action that carried it out (none when nothing was written: forget, hold, or an update that
 * changed nothing) and the memory it was kept as, updated or marked.
 */
final readonly class Candidate
{
    public function __construct(
        public Id $id,
        public Mind $mind,
        public string $proposalId,
        public string $service,
        public string $recordId,
        public CandidateMessage $message,
        public string $payloadHash,
        public DateTimeImmutable $arrivedAt,
        public CandidateState $state,
        public ?Decision $decision,
        public ?DateTimeImmutable $decidedAt,
        public ?Id $actionId,
        public ?Id $memoryId,
        public ?string $error,
    ) {
    }

    /** A proposal that has just arrived: waiting for the intake. */
    public static function arrived(
        Id $id,
        Mind $mind,
        string $proposalId,
        string $service,
        string $recordId,
        CandidateMessage $message,
        string $payloadHash,
        DateTimeImmutable $now,
    ): self {
        return new self(
            $id,
            $mind,
            $proposalId,
            $service,
            $recordId,
            $message,
            $payloadHash,
            $now,
            CandidateState::Waiting,
            null,
            null,
            null,
            null,
            null,
        );
    }

    /** Whether this one arrived before the other: by the moment, then by id. */
    public function arrivedBefore(self $other): bool
    {
        return ($this->arrivedAt <=> $other->arrivedAt ?: strcmp($this->id->asString(), $other->id->asString())) < 0;
    }

    /** Decided and carried out, by that action when it wrote anything; its text (a mail's body) is dropped. */
    public function decided(Decision $decision, DateTimeImmutable $now, ?Id $action, ?Id $memory): self
    {
        return $this->with(
            CandidateState::Decided,
            $decision,
            $now,
            $action,
            $memory,
            null,
            $this->message->withoutEvidence(),
        );
    }

    /** Held for an answer: the decision is the hold, with its choices. */
    public function held(Decision $decision, DateTimeImmutable $now): self
    {
        return $this->with(CandidateState::Held, $decision, $now, null, null, null, $this->message);
    }

    /** The decision could not be carried out: why. */
    public function failed(Decision $decision, DateTimeImmutable $now, string $error): self
    {
        return $this->with(CandidateState::Failed, $decision, $now, null, null, $error, $this->message);
    }

    /** The same candidate with its message reduced to its reference (a forgotten mail, once it is old). */
    public function emptied(): self
    {
        return new self(
            $this->id,
            $this->mind,
            $this->proposalId,
            $this->service,
            $this->recordId,
            $this->message->emptied(),
            $this->payloadHash,
            $this->arrivedAt,
            $this->state,
            $this->decision,
            $this->decidedAt,
            $this->actionId,
            $this->memoryId,
            $this->error,
        );
    }

    private function with(
        CandidateState $state,
        Decision $decision,
        DateTimeImmutable $now,
        ?Id $action,
        ?Id $memory,
        ?string $error,
        CandidateMessage $message,
    ): self {
        return new self(
            $this->id,
            $this->mind,
            $this->proposalId,
            $this->service,
            $this->recordId,
            $message,
            $this->payloadHash,
            $this->arrivedAt,
            $state,
            $decision,
            $now,
            $action,
            $memory,
            $error,
        );
    }
}
