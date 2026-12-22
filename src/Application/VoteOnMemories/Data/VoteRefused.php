<?php

declare(strict_types=1);

namespace App\Application\VoteOnMemories\Data;

use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\VoteOnMemories\Error\CantBeInTheCore;
use App\Application\VoteOnMemories\Error\HasVotes;
use App\Domain\Memory\InvalidValue;

/** A vote that can't be counted: which one of those asked for (from 0), and why. */
final readonly class VoteRefused
{
    public function __construct(
        public int $index,
        public InvalidValue|NotFound|MemoryIsDeleted|CantBeInTheCore|HasVotes $why,
    ) {
    }
}
