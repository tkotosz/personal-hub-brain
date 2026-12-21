<?php

declare(strict_types=1);

namespace App\Application\DeleteMemory\Error;

use App\Domain\Memory\MemoryRef;
use Turnout\Pipeline\DomainError;

/** The memory was deleted before. */
final readonly class AlreadyDeleted implements DomainError
{
    public function __construct(public MemoryRef $memory)
    {
    }
}
