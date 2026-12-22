<?php

declare(strict_types=1);

namespace App\Application\ReadCore;

use App\Application\ReadCore\Component\ReadCoreMemories;
use App\Application\ReadCore\Data\CoreToRead;
use App\Application\Shared\Data\Core;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The memories every conversation starts with, chosen by votes, and those closest to getting in. */
final readonly class ReadCore
{
    /** @return Pipeline<CoreToRead, Core, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(CoreToRead::class, 'Read the core')
            ->pipe(ReadCoreMemories::class);
    }
}
