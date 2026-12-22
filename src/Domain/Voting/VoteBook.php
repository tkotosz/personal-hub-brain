<?php

declare(strict_types=1);

namespace App\Domain\Voting;

use App\Domain\Memory\MemoryRef;
use DateTimeImmutable;
use RuntimeException;

/** Where the votes on memories are kept. It can be down, as a database can: that throws. */
interface VoteBook
{
    /**
     * Keeps the vote, in place of the voter's vote of the same kind on the same memory that day.
     *
     * @throws RuntimeException
     */
    public function keep(Vote $vote): void;

    /**
     * The votes cast at this moment or later, of memories deleted or not, the newest first.
     *
     * @return list<Vote>
     * @throws RuntimeException
     */
    public function since(DateTimeImmutable $moment): array;
}
