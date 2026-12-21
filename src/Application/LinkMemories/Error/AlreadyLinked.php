<?php

declare(strict_types=1);

namespace App\Application\LinkMemories\Error;

use App\Domain\Memory\ItemRef;
use Turnout\Pipeline\DomainError;

/** The two memories already have a link of this type, this way round. */
final readonly class AlreadyLinked implements DomainError
{
    public function __construct(public ItemRef $link)
    {
    }
}
