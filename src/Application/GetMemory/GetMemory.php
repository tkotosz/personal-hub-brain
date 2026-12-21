<?php

declare(strict_types=1);

namespace App\Application\GetMemory;

use App\Application\GetMemory\Component\FindView;
use App\Application\GetMemory\Data\WhichMemory;
use App\Application\GetMemory\ReadModel\MemoryView;
use App\Application\Shared\Error\NotFound;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** One memory, with everything it has and the memories it is linked to. */
final readonly class GetMemory
{
    /** @return Pipeline<WhichMemory, MemoryView, InvalidValue|NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(WhichMemory::class, 'Get a memory')
            ->pipe(FindView::class);
    }
}
