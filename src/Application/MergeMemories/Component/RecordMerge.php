<?php

declare(strict_types=1);

namespace App\Application\MergeMemories\Component;

use App\Application\MergeMemories\Data\Merged;
use App\Application\MergeMemories\Data\MergePlan;
use App\Application\Shared\Recorder;
use App\Domain\ChangeLog\ChangedMeanwhile;

/** The merge recorded as one action; a preview records nothing and only says what it would do. */
final readonly class RecordMerge
{
    public function __construct(private Recorder $recorder)
    {
    }

    public function __invoke(MergePlan $plan): Merged|ChangedMeanwhile
    {
        if ($plan->preview) {
            return new Merged($plan->summary, null);
        }
        $action = $this->recorder->record($plan->by, $plan->reason, $plan->changes);

        return $action instanceof ChangedMeanwhile ? $action : new Merged($plan->summary, $action);
    }
}
