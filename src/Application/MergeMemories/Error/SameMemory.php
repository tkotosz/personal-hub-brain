<?php

declare(strict_types=1);

namespace App\Application\MergeMemories\Error;

use App\Domain\Memory\MemoryRef;
use Turnout\Pipeline\DomainError;

/** A memory can't be merged into itself. */
final readonly class SameMemory implements DomainError
{
    public function __construct(public MemoryRef $memory)
    {
    }
}
