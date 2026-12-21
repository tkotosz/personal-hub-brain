<?php

declare(strict_types=1);

namespace App\Application\UnmergeMemories\Component;

use App\Application\Shared\Recorder;
use App\Application\UnmergeMemories\Data\Unmerged;
use App\Application\UnmergeMemories\Data\UnmergePlan;
use App\Domain\ChangeLog\ChangedMeanwhile;

/** The unmerge recorded as one action of its own (undoing it merges the two again). */
final readonly class RecordUnmerge
{
    public function __construct(private Recorder $recorder)
    {
    }

    public function __invoke(UnmergePlan $plan): Unmerged|ChangedMeanwhile
    {
        $action = $this->recorder->record($plan->by, $plan->reason, $plan->changes);

        return $action instanceof ChangedMeanwhile
            ? $action
            : new Unmerged($plan->merge, $plan->kept, $plan->back, $action);
    }
}
