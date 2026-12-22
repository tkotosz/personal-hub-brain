<?php

declare(strict_types=1);

namespace App\Domain\Voting;

use App\Domain\Memory\MemoryRef;
use DateTimeImmutable;

/** A memory with its votes, and what they count together at one moment: its score. */
final readonly class VotedMemory
{
    /** @param list<Vote> $votes the newest first */
    private function __construct(public MemoryRef $memory, public array $votes, public float $score)
    {
    }

    /**
     * The memories these votes are on, the highest score first (then by id).
     *
     * @param list<Vote> $votes the newest first
     * @return list<self>
     */
    public static function ranked(array $votes, DateTimeImmutable $now): array
    {
        $byMemory = [];
        foreach ($votes as $vote) {
            $byMemory[$vote->memory->asString()][] = $vote;
        }
        $ranked = array_map(static fn (array $votes): self => new self(
            $votes[0]->memory,
            $votes,
            array_sum(array_map(static fn (Vote $vote): float => $vote->pointsAt($now), $votes)),
        ), array_values($byMemory));
        usort($ranked, static fn (self $a, self $b): int => $b->score <=> $a->score
            ?: strcmp($a->memory->asString(), $b->memory->asString()));

        return $ranked;
    }
}
