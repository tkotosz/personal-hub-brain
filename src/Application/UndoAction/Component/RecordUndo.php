<?php

declare(strict_types=1);

namespace App\Application\UndoAction\Component;

use App\Application\Shared\Recorder;
use App\Application\UndoAction\Data\Undone;
use App\Application\UndoAction\Data\UndoToRecord;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\MemoryStore;
use RuntimeException;

/**
 * The reversed changes recorded as an action of its own, naming the action whose changes it
 * reverses; its reason names the action taken back.
 */
final readonly class RecordUndo
{
    public function __construct(private Recorder $recorder, private MemoryStore $store)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(UndoToRecord $undo): Undone|ChangedMeanwhile
    {
        $action = $undo->takenBack;
        $recorded = $this->recorder->record(
            $undo->by,
            "undo: {$action->reason}",
            $undo->changes,
            $undo->reversed->action->id,
        );
        if ($recorded instanceof ChangedMeanwhile) {
            return $recorded;
        }

        $takenBack = $this->store->recorded($action->id);

        return new Undone(
            $takenBack ?? throw new RuntimeException("The action {$action->id->asString()} is not in the log"),
            $recorded,
        );
    }
}
