<?php

declare(strict_types=1);

namespace App\Domain\Voting;

/** What a vote was: a vote up or down, what a memory moved in from elsewhere started with, or an opening. */
enum VoteKind: string
{
    case Vote = 'vote';
    case Starting = 'starting';
    case Opened = 'opened';
}
