<?php

declare(strict_types=1);

namespace App\Application\VoteOnMemories\Data;

use App\Application\Shared\Data\By;

/** Votes on several memories at once. */
final readonly class VotesToCast
{
    public const int MOST = 50;

    /** @param list<MemoryVote> $votes */
    public function __construct(public By $by, public array $votes)
    {
    }
}
