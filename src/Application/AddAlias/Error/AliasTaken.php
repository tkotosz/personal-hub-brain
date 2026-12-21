<?php

declare(strict_types=1);

namespace App\Application\AddAlias\Error;

use App\Domain\Memory\ItemRef;
use Turnout\Pipeline\DomainError;

/** The memory already has this name as an alias (whatever the letters' case). */
final readonly class AliasTaken implements DomainError
{
    public function __construct(public string $alias, public ItemRef $existing)
    {
    }
}
