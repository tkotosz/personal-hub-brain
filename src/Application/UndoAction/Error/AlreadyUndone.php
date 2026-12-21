<?php

declare(strict_types=1);

namespace App\Application\UndoAction\Error;

use App\Domain\Memory\Id;
use Turnout\Pipeline\DomainError;

/** The action was taken back before, by this undo (undo that to bring the action back). */
final readonly class AlreadyUndone implements DomainError
{
    public function __construct(public Id $action, public Id $by)
    {
    }
}
