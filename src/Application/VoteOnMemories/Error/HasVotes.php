<?php

declare(strict_types=1);

namespace App\Application\VoteOnMemories\Error;

use App\Domain\Memory\MemoryRef;
use Turnout\Pipeline\DomainError;

/** Only a memory nobody has voted on can be given starting votes. */
final readonly class HasVotes implements DomainError
{
    public function __construct(public MemoryRef $memory)
    {
    }
}
