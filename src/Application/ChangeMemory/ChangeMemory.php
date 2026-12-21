<?php

declare(strict_types=1);

namespace App\Application\ChangeMemory;

use App\Application\ChangeMemory\Component\ApplyChanges;
use App\Application\ChangeMemory\Data\MemoryChanges;
use App\Application\ChangeMemory\Error\FieldLocked;
use App\Application\Shared\Component\CheckPointedMemories;
use App\Application\Shared\Component\RecordMemory;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * Fields of a memory are changed: checked, the memories it newly points at found, recorded as one
 * action; nothing is recorded when nothing differs.
 */
final readonly class ChangeMemory
{
    /**
     * @return Pipeline<
     *     MemoryChanges,
     *     Recorded,
     *     InvalidValue|NotFound|MemoryIsDeleted|FieldLocked|ChangedMeanwhile|BrokenPipe
     * >
     */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(MemoryChanges::class, 'Change a memory')
            ->pipe(ApplyChanges::class)
            ->pipe(CheckPointedMemories::class)
            ->pipe(RecordMemory::class);
    }
}
