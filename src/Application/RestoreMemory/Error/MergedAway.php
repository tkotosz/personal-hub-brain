<?php

declare(strict_types=1);

namespace App\Application\RestoreMemory\Error;

use App\Domain\Memory\MemoryRef;
use Turnout\Pipeline\DomainError;

/**
 * The memory was merged into another: restoring it alone would leave what moved on the other and
 * its `merged_into` link on a live memory. Unmerging takes the merge back instead.
 */
final readonly class MergedAway implements DomainError
{
    public function __construct(public MemoryRef $memory, public MemoryRef $into)
    {
    }
}
