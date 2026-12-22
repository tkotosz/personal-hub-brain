<?php

declare(strict_types=1);

namespace App\Application\CountOpening;

use App\Application\CountOpening\Component\Count;
use App\Application\CountOpening\Data\MemoryOpened;
use App\Application\CountOpening\Data\OpeningSeen;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** An agent opened a memory: a small vote for it. */
final readonly class CountOpening
{
    /** @return Pipeline<MemoryOpened, OpeningSeen, InvalidValue|NotFound|MemoryIsDeleted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(MemoryOpened::class, 'Count an opening')
            ->pipe(Count::class);
    }
}
