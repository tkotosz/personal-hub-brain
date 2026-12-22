<?php

declare(strict_types=1);

namespace App\Domain\ChangeLog;

use App\Domain\Memory\Id;
use App\Domain\Memory\Maker;

/** An action as the change log keeps it: its changes in the order made, and the undo that took it back, if one did. */
final readonly class RecordedAction
{
    /** @param list<RowChange> $changes */
    public function __construct(public Action $action, public array $changes, public ?Id $undoneBy)
    {
    }

    /**
     * Whether this maker sees it and may take it back: its own, and one that touched only what it
     * reaches. The reason names memories, so one that touched another agent's is not shown.
     */
    public function isOpenTo(Maker $maker): bool
    {
        return $this->action->actor === $maker
            || array_all($this->changes, static fn (RowChange $change): bool => $change->isWithinReachOf($maker));
    }
}
