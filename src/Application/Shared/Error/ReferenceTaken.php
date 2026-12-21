<?php

declare(strict_types=1);

namespace App\Application\Shared\Error;

use App\Domain\Memory\MemoryRef;
use Turnout\Pipeline\DomainError;

/** The address is already a reference of a memory (this one or another): an address belongs to one memory at most. */
final readonly class ReferenceTaken implements DomainError
{
    public function __construct(public string $address, public MemoryRef $memory)
    {
    }
}
