<?php

declare(strict_types=1);

namespace App\Application\MergeMemories;

use App\Application\MergeMemories\Component\PlanMerge;
use App\Application\MergeMemories\Component\RecordMerge;
use App\Application\MergeMemories\Data\MemoriesToMerge;
use App\Application\MergeMemories\Data\Merged;
use App\Application\MergeMemories\Error\BothLed;
use App\Application\MergeMemories\Error\DifferentKinds;
use App\Application\MergeMemories\Error\DifferentMinds;
use App\Application\MergeMemories\Error\KeepTheLed;
use App\Application\MergeMemories\Error\SameMemory;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * Two memories that are the same thing become one, in one action: everything the one merged held
 * moves to the one kept, which stays as it is and fills only what it lacks; the merged one is
 * deleted and leads to the kept one. A preview says what would happen and records nothing.
 */
final readonly class MergeMemories
{
    /**
     * @return Pipeline<MemoriesToMerge, Merged, InvalidValue|NotFound|MemoryIsDeleted|SameMemory|DifferentKinds|DifferentMinds|BothLed|KeepTheLed|ChangedMeanwhile|BrokenPipe>
     */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(MemoriesToMerge::class, 'Merge two memories')
            ->pipe(PlanMerge::class)
            ->pipe(RecordMerge::class);
    }
}
