<?php

declare(strict_types=1);

namespace App\Application\SaveGuidance\Error;

use App\Domain\Memory\MemoryRef;
use Turnout\Pipeline\DomainError;

/** The memory has more than one note, so its text can't be replaced as a whole. */
final readonly class SeveralNotes implements DomainError
{
    public function __construct(public MemoryRef $memory, public int $notes)
    {
    }
}
