<?php

declare(strict_types=1);

namespace App\Application\UndoAction\Data;

use App\Application\Shared\Data\By;

/** An action to take back, by its id. */
final readonly class ActionToUndo
{
    public function __construct(public By $by, public string $action)
    {
    }
}
