<?php

declare(strict_types=1);

namespace App\Application\ImportMemories\Error;

use Turnout\Pipeline\DomainError;

/**
 * Something the import would add is there already, or twice in the import: a memory, note, alias,
 * reference or link of that id, a reference's address, an alias's name on its memory.
 */
final readonly class AlreadyTaken implements DomainError
{
    public function __construct(public string $what, public string $ref)
    {
    }
}
