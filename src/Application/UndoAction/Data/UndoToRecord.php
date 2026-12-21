<?php

declare(strict_types=1);

namespace App\Application\UndoAction\Data;

use App\Application\Shared\Data\By;
use App\Domain\ChangeLog\Action;
use App\Domain\ChangeLog\RecordedAction;
use App\Domain\ChangeLog\RowChange;

/**
 * The action to take back, the action whose changes are reversed to do it (the action itself, or
 * the newest undo of its chain when its undo was undone), and those changes, reversed, newest first.
 */
final readonly class UndoToRecord
{
    /** @param non-empty-list<RowChange> $changes */
    public function __construct(
        public By $by,
        public Action $takenBack,
        public RecordedAction $reversed,
        public array $changes,
    ) {
    }
}
