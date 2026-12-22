<?php

declare(strict_types=1);

namespace App\Application\VoteOnMemories;

use App\Application\VoteOnMemories\Component\Cast;
use App\Application\VoteOnMemories\Data\VotesCast;
use App\Application\VoteOnMemories\Data\VotesToCast;
use App\Application\VoteOnMemories\Error\NotAVoter;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The owner or an agent says which memories helped, and which were there and did not: that decides the core. */
final readonly class VoteOnMemories
{
    /** @return Pipeline<VotesToCast, VotesCast, NotAVoter|InvalidValue|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(VotesToCast::class, 'Vote on memories')
            ->pipe(Cast::class);
    }
}
