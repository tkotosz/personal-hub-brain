<?php

declare(strict_types=1);

namespace App\Application\ApproveGuidance\Error;

use App\Domain\Memory\MemoryRef;
use Turnout\Pipeline\DomainError;

/** The memory says something else than what the owner read: nothing was approved. */
final readonly class TextChanged implements DomainError
{
    public function __construct(public MemoryRef $memory)
    {
    }
}
