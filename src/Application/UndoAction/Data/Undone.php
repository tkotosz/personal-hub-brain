<?php

declare(strict_types=1);

namespace App\Application\UndoAction\Data;

use App\Domain\ChangeLog\RecordedAction;
use App\Domain\Memory\Id;

/** The action taken back, as the change log keeps it now, and the undo recorded (itself an action, which can be undone in turn). */
final readonly class Undone
{
    public function __construct(public RecordedAction $takenBack, public Id $undo)
    {
    }
}
