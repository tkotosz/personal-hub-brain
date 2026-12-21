<?php

declare(strict_types=1);

namespace App\Application\RecentActions\ReadModel;

use App\Domain\ChangeLog\Action;
use App\Domain\ChangeLog\RecordedAction;
use App\Domain\Memory\Id;

/** An action as the list shows it: how many rows it changed and the undo that took it back, if one did. */
final readonly class ActionSummary
{
    public function __construct(public Action $action, public int $changedRows, public ?Id $undoneBy)
    {
    }

    public static function of(RecordedAction $recorded): self
    {
        return new self($recorded->action, count($recorded->changes), $recorded->undoneBy);
    }
}
