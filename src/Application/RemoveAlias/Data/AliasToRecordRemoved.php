<?php

declare(strict_types=1);

namespace App\Application\RemoveAlias\Data;

use App\Application\Shared\Data\By;
use App\Domain\Memory\Alias;
use App\Domain\Memory\MemoryRef;

/** An alias found, to remove from the memory it is on (named for the action's reason). */
final readonly class AliasToRecordRemoved
{
    public function __construct(public By $by, public Alias $alias, public MemoryRef $memory, public string $reason)
    {
    }
}
