<?php

declare(strict_types=1);

namespace App\Application\LinkMemories\Error;

use App\Domain\Memory\MemoryRef;
use Turnout\Pipeline\DomainError;

/** A memory can't be linked to itself. */
final readonly class LinkToItself implements DomainError
{
    public function __construct(public MemoryRef $memory)
    {
    }
}
