<?php

declare(strict_types=1);

namespace App\Infrastructure\Memory;

use App\Domain\ChangeLog\Announcement;
use App\Domain\ChangeLog\Announcements;
use App\Domain\Intake\Candidate;
use App\Domain\Intake\Candidates;
use App\Domain\Intake\CandidateState;
use App\Domain\Intake\HeldPosition;
use App\Domain\Intake\Outcome;
use App\Domain\Memory\Id;
use App\Domain\Memory\Kind;
use DateTimeImmutable;
use RuntimeException;

/**
 * Candidates in memory, for the tests: ids counted, so a scenario's candidates sort as they
 * arrived. What a real store records in the outbox is kept in a list (`announced()`).
 */
final class InMemoryCandidates implements Candidates
{
    /** @var array<string, Candidate> by id */
    private array $candidates = [];

    /** @var list<Announcement> everything announced, in order */
    private array $announced = [];

    private int $made = 0;

    public function nextId(): Id
    {
        $this->made++;
        $id = Id::from(sprintf('00000000-0000-7000-a000-%012d', $this->made));

        return $id instanceof Id ? $id : throw new RuntimeException('A counted id that is not one');
    }

    public function add(Candidate $candidate): ?Candidate
    {
        $existing = $this->byProposalId($candidate->proposalId);
        if ($existing !== null) {
            return $existing;
        }
        $this->candidates[$candidate->id->asString()] = $candidate;
        $this->announced[] = Announcements::proposalReceived($candidate->proposalId, $candidate->id);

        return null;
    }

    public function save(Candidate $candidate): void
    {
        $this->candidates[$candidate->id->asString()] = $candidate;
    }

    public function claim(Candidate $candidate): bool
    {
        $stored = $this->candidates[$candidate->id->asString()] ?? null;

        return $stored !== null && $stored->state === $candidate->state;
    }

    public function newerOf(Candidate $candidate): ?Candidate
    {
        $newest = null;
        foreach ($this->candidates as $other) {
            if (
                $other->service === $candidate->service
                && $other->recordId === $candidate->recordId
                && ($other->state === CandidateState::Held || $other->state === CandidateState::Decided)
                && $candidate->arrivedBefore($other)
                && ($newest === null || $newest->arrivedBefore($other))
            ) {
                $newest = $other;
            }
        }

        return $newest;
    }

    public function byProposalId(string $proposalId): ?Candidate
    {
        foreach ($this->candidates as $candidate) {
            if ($candidate->proposalId === $proposalId) {
                return $candidate;
            }
        }

        return null;
    }

    public function inState(CandidateState $state, ?string $service, int $most): array
    {
        $found = array_values(array_filter(
            $this->candidates,
            static fn (Candidate $candidate): bool => $candidate->state === $state
                && ($service === null || $candidate->service === $service),
        ));
        usort($found, static fn (Candidate $a, Candidate $b): int => $a->arrivedAt <=> $b->arrivedAt
            ?: strcmp($a->id->asString(), $b->id->asString()));

        return array_slice($found, 0, $most);
    }

    public function held(?string $service, ?HeldPosition $after, int $most): array
    {
        $found = $this->inState(CandidateState::Held, $service, PHP_INT_MAX);
        if ($after !== null) {
            $found = array_values(array_filter(
                $found,
                static fn (Candidate $candidate): bool => ($candidate->arrivedAt <=> $after->arrivedAt
                    ?: strcmp($candidate->id->asString(), $after->id->asString())) > 0,
            ));
        }

        return array_slice($found, 0, $most);
    }

    public function countHeld(?string $service): int
    {
        return count($this->inState(CandidateState::Held, $service, PHP_INT_MAX));
    }

    public function heldOf(string $service, string $recordId): array
    {
        return array_values(array_filter(
            $this->inState(CandidateState::Held, $service, PHP_INT_MAX),
            static fn (Candidate $candidate): bool => $candidate->recordId === $recordId,
        ));
    }

    public function forgottenMailBefore(DateTimeImmutable $before, int $most): array
    {
        $found = array_values(array_filter(
            $this->candidates,
            static fn (Candidate $candidate): bool => $candidate->state === CandidateState::Decided
                && $candidate->decision?->outcome === Outcome::Forget
                && $candidate->message->kind === Kind::Mail
                && !$candidate->message->isEmptied()
                && $candidate->decidedAt !== null
                && $candidate->decidedAt < $before,
        ));
        usort($found, static fn (Candidate $a, Candidate $b): int => $a->decidedAt <=> $b->decidedAt
            ?: strcmp($a->id->asString(), $b->id->asString()));

        return array_slice($found, 0, $most);
    }

    /**
     * Everything announced, oldest first: what a real store records in the outbox.
     *
     * @return list<Announcement>
     */
    public function announced(): array
    {
        return $this->announced;
    }
}
