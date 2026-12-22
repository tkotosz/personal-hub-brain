<?php

declare(strict_types=1);

namespace App\Application\VoteOnMemories\Error;

use App\Domain\Memory\MemoryRef;
use App\Domain\Voting\Unfit;
use Turnout\Pipeline\DomainError;

/** Votes on this memory would count for nothing: it can't be in the core. */
final readonly class CantBeInTheCore implements DomainError
{
    public function __construct(public MemoryRef $memory, public Unfit $why)
    {
    }
}
