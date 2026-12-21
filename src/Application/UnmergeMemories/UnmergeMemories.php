<?php

declare(strict_types=1);

namespace App\Application\UnmergeMemories;

use App\Application\Shared\Error\NotFound;
use App\Application\UnmergeMemories\Component\PlanUnmerge;
use App\Application\UnmergeMemories\Component\RecordUnmerge;
use App\Application\UnmergeMemories\Data\MergeToTakeBack;
use App\Application\UnmergeMemories\Data\Unmerged;
use App\Application\UnmergeMemories\Error\MergeTakenBack;
use App\Application\UnmergeMemories\Error\NotAMerge;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * A merge taken back when undoing it is blocked (something changed what it moved since): the
 * memory merged away comes back with what the merge took from it, as a new action. What arrived
 * on the kept memory after the merge stays there.
 */
final readonly class UnmergeMemories
{
    /** @return Pipeline<MergeToTakeBack, Unmerged, InvalidValue|NotFound|NotAMerge|MergeTakenBack|ChangedMeanwhile|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(MergeToTakeBack::class, 'Unmerge two memories')
            ->pipe(PlanUnmerge::class)
            ->pipe(RecordUnmerge::class);
    }
}
