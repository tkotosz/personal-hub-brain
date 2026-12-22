<?php

declare(strict_types=1);

namespace App\Application\VoteOnMemories\Data;

use App\Domain\Memory\MemoryRef;

/** A memory whose vote counted: its score with it, and whether that puts it in the core. */
final readonly class VoteCounted
{
    public function __construct(public MemoryRef $memory, public float $score, public bool $inCore)
    {
    }
}
