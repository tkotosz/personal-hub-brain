<?php

declare(strict_types=1);

namespace App\Application\RestoreMemory;

use App\Application\RestoreMemory\Component\Unmark;
use App\Application\RestoreMemory\Data\MemoryToRestore;
use App\Application\RestoreMemory\Error\MergedAway;
use App\Application\RestoreMemory\Error\NotDeleted;
use App\Application\Shared\Component\RecordMemory;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Error\NotFound;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** A deleted memory is restored, with everything it had; one merged away is unmerged instead. */
final readonly class RestoreMemory
{
    /**
     * @return Pipeline<
     *     MemoryToRestore,
     *     Recorded,
     *     InvalidValue|NotFound|NotDeleted|MergedAway|ChangedMeanwhile|BrokenPipe
     * >
     */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(MemoryToRestore::class, 'Restore a memory')
            ->pipe(Unmark::class)
            ->pipe(RecordMemory::class);
    }
}
