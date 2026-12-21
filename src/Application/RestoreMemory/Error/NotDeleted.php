<?php

declare(strict_types=1);

namespace App\Application\RestoreMemory\Error;

use App\Domain\Memory\MemoryRef;
use Turnout\Pipeline\DomainError;

/** The memory is not deleted: there is nothing to restore. */
final readonly class NotDeleted implements DomainError
{
    public function __construct(public MemoryRef $memory)
    {
    }
}
