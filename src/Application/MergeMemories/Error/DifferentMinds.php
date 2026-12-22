<?php

declare(strict_types=1);

namespace App\Application\MergeMemories\Error;

use App\Domain\Memory\MemoryRef;
use Turnout\Pipeline\DomainError;

/** Only two memories of one mind are merged: the owner's, or an agent's. */
final readonly class DifferentMinds implements DomainError
{
    public function __construct(public MemoryRef $keep, public MemoryRef $merge)
    {
    }
}
