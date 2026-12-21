<?php

declare(strict_types=1);

namespace App\Domain\ChangeLog;

use App\Domain\Memory\Id;

/** An action as the change log keeps it: its changes in the order made, and the undo that took it back, if one did. */
final readonly class RecordedAction
{
    /** @param list<RowChange> $changes */
    public function __construct(public Action $action, public array $changes, public ?Id $undoneBy)
    {
    }
}
