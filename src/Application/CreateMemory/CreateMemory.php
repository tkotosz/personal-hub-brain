<?php

declare(strict_types=1);

namespace App\Application\CreateMemory;

use App\Application\CreateMemory\Component\MakeMemory;
use App\Application\CreateMemory\Data\NewMemory;
use App\Application\Shared\Component\CheckPointedMemories;
use App\Application\Shared\Component\RecordMemory;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** A memory is made: its fields checked, the memories it points at found, then recorded as one action. */
final readonly class CreateMemory
{
    /** @return Pipeline<NewMemory, Recorded, InvalidValue|NotFound|MemoryIsDeleted|ChangedMeanwhile|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NewMemory::class, 'Create a memory')
            ->pipe(MakeMemory::class)
            ->pipe(CheckPointedMemories::class)
            ->pipe(RecordMemory::class);
    }
}
