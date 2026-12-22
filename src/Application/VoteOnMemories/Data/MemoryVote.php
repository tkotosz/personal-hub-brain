<?php

declare(strict_types=1);

namespace App\Application\VoteOnMemories\Data;

/** A vote as it is asked for: the memory (`owner/<id>`), up or down, why, or how many it starts with. */
final readonly class MemoryVote
{
    public function __construct(
        public string $memory,
        public bool $up,
        public ?string $reason = null,
        public ?int $starting = null,
    ) {
    }
}
