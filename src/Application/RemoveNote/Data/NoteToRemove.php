<?php

declare(strict_types=1);

namespace App\Application\RemoveNote\Data;

use App\Application\Shared\Data\By;

/** A note (`owner/<id>`) to remove. */
final readonly class NoteToRemove
{
    public function __construct(public By $by, public string $note)
    {
    }
}
