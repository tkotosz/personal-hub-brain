<?php

declare(strict_types=1);

namespace App\Application\Shared\Component;

use App\Application\Shared\Data\MemoryToRecord;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Recorder;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\Table;

/** The memory added or changed, as one action; nothing when it is unchanged. */
final readonly class RecordMemory
{
    public function __construct(private Recorder $recorder)
    {
    }

    public function __invoke(MemoryToRecord $memory): Recorded|ChangedMeanwhile
    {
        $after = $memory->after->toRow();
        $before = $memory->before?->toRow();
        if ($before === $after) {
            return new Recorded($memory->after->ref->asString(), null, $memory->after->ref->asString());
        }
        $change = $before === null
            ? RowChange::add(Table::Memories, $after)
            : RowChange::update(Table::Memories, $before, $after);
        $action = $this->recorder->record($memory->by, $memory->reason, [$change]);

        return $action instanceof ChangedMeanwhile ? $action : new Recorded($memory->after->ref->asString(), $action, $memory->after->ref->asString());
    }
}
