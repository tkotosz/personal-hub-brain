<?php

declare(strict_types=1);

namespace App\Application\MergeMemories\Error;

use App\Domain\Memory\MemoryRef;
use Turnout\Pipeline\DomainError;

/** The memory to merge holds a reference of its kind's leading service and the one to keep does not: keep that one instead, as its fields follow the service. */
final readonly class KeepTheLed implements DomainError
{
    public function __construct(public MemoryRef $led, public string $service)
    {
    }
}
