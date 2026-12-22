<?php

declare(strict_types=1);

namespace App\Infrastructure\Memory;

use App\Domain\Voting\Vote;
use App\Domain\Voting\VoteBook;
use DateTimeImmutable;

/** The votes on memories, in memory, for the tests. */
final class InMemoryVoteBook implements VoteBook
{
    /** @var array<string, Vote> by memory, voter, kind and day */
    private array $kept = [];

    public function __construct(private readonly InMemoryMemoryStore $store)
    {
    }

    public function keep(Vote $vote): void
    {
        $key = implode(' ', [$vote->memory->asString(), $vote->by->value, $vote->kind->value, $vote->day()]);
        $this->kept[$key] = $vote;
    }

    public function since(DateTimeImmutable $moment): array
    {
        // a memory whose making was undone takes its votes with it, as the database's cascade does
        $votes = array_values(array_filter(
            $this->kept,
            fn (Vote $vote): bool => $vote->at >= $moment && $this->store->memory($vote->memory) !== null,
        ));
        usort($votes, static fn (Vote $a, Vote $b): int => $b->at <=> $a->at
            ?: [$a->memory->asString(), $a->by->value, $a->kind->value]
            <=> [$b->memory->asString(), $b->by->value, $b->kind->value]);

        return $votes;
    }
}
