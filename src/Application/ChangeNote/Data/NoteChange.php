<?php

declare(strict_types=1);

namespace App\Application\ChangeNote\Data;

use App\Application\Shared\Data\By;

/** A note (`owner/<id>`) to rewrite. */
final readonly class NoteChange
{
    public function __construct(public By $by, public string $note, public string $text)
    {
    }
}
