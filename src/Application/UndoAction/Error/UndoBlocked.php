<?php

declare(strict_types=1);

namespace App\Application\UndoAction\Error;

use App\Domain\ChangeLog\Action;
use Turnout\Pipeline\DomainError;

/**
 * Later actions changed what the action changed, point at a memory it made, or added again what it
 * removed: nothing is undone. Undo those first, newest first, then try again; or leave it.
 */
final readonly class UndoBlocked implements DomainError
{
    /** @param list<Action> $by the actions in the way, oldest first; an agent's lacks those on another agent's memories */
    public function __construct(public array $by)
    {
    }
}
