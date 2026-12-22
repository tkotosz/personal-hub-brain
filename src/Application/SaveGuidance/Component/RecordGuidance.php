<?php

declare(strict_types=1);

namespace App\Application\SaveGuidance\Component;

use App\Application\SaveGuidance\Data\GuidanceSaved;
use App\Application\SaveGuidance\Data\GuidanceToRecord;
use App\Application\Shared\Recorder;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Guidance\GuidanceBook;
use App\Domain\Intake\Atomically;
use RuntimeException;

/** The memory's change as one action, and that it guides or waits to, together or not at all. */
final readonly class RecordGuidance
{
    public function __construct(
        private Atomically $atomically,
        private Recorder $recorder,
        private GuidanceBook $book,
    ) {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(GuidanceToRecord $record): GuidanceSaved|ChangedMeanwhile
    {
        return $this->atomically->run(function () use ($record): GuidanceSaved|ChangedMeanwhile {
            $action = $record->changes === []
                ? null
                : $this->recorder->record($record->by, $record->reason, $record->changes);
            if ($action instanceof ChangedMeanwhile) {
                return $action;
            }
            if ($this->book->of($record->saved->guidance->memory) === null) {
                $this->book->keep($record->saved->guidance);
            }

            return new GuidanceSaved($record->saved, $action);
        });
    }
}
