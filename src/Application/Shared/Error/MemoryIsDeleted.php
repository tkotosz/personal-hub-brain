<?php

declare(strict_types=1);

namespace App\Application\Shared\Error;

use App\Domain\Memory\MemoryRef;
use Turnout\Pipeline\DomainError;

/** The memory is deleted: nothing of it changes until it is restored. */
final readonly class MemoryIsDeleted implements DomainError
{
    public function __construct(public MemoryRef $memory)
    {
    }
}
