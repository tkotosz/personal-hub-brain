<?php

declare(strict_types=1);

namespace App\Application\VoteOnMemories\Data;

/** The votes that counted, and those that can't: one that can't doesn't stop the others. */
final readonly class VotesCast
{
    /**
     * @param list<VoteCounted> $counted
     * @param list<VoteRefused> $refused
     */
    public function __construct(public array $counted, public array $refused)
    {
    }
}
