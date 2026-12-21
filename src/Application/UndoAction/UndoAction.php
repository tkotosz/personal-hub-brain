<?php

declare(strict_types=1);

namespace App\Application\UndoAction;

use App\Application\Shared\Error\NotFound;
use App\Application\UndoAction\Component\PlanUndo;
use App\Application\UndoAction\Component\RecordUndo;
use App\Application\UndoAction\Data\ActionToUndo;
use App\Application\UndoAction\Data\Undone;
use App\Application\UndoAction\Error\AlreadyUndone;
use App\Application\UndoAction\Error\UndoBlocked;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** An action is taken back as a whole, or not at all. */
final readonly class UndoAction
{
    /**
     * @return Pipeline<ActionToUndo, Undone,
     *     InvalidValue|NotFound|AlreadyUndone|UndoBlocked|ChangedMeanwhile|BrokenPipe>
     */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ActionToUndo::class, 'Undo an action')
            ->pipe(PlanUndo::class)
            ->pipe(RecordUndo::class);
    }
}
