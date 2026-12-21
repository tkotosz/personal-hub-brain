<?php

declare(strict_types=1);

namespace App\Application\DeleteMemory;

use App\Application\DeleteMemory\Component\MarkDeleted;
use App\Application\DeleteMemory\Data\MemoryToDelete;
use App\Application\DeleteMemory\Error\AlreadyDeleted;
use App\Application\Shared\Component\RecordMemory;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Error\NotFound;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** A memory is deleted: marked, kept, and restorable. */
final readonly class DeleteMemory
{
    /** @return Pipeline<MemoryToDelete, Recorded, InvalidValue|NotFound|AlreadyDeleted|ChangedMeanwhile|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(MemoryToDelete::class, 'Delete a memory')
            ->pipe(MarkDeleted::class)
            ->pipe(RecordMemory::class);
    }
}
