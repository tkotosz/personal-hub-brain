<?php

declare(strict_types=1);

namespace App\Application\VoteOnMemories\Error;

use Turnout\Pipeline\DomainError;

/** Only the owner and the agents vote: they are who the memories are for. */
final readonly class NotAVoter implements DomainError
{
}
