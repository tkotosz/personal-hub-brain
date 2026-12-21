<?php

declare(strict_types=1);

namespace App\Application\AddNote\Data;

use App\Application\Shared\Data\By;

/** A note to add to a memory (`owner/<id>`). */
final readonly class NoteToAdd
{
    public function __construct(public By $by, public string $memory, public string $text)
    {
    }
}
