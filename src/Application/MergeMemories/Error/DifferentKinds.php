<?php

declare(strict_types=1);

namespace App\Application\MergeMemories\Error;

use App\Domain\Memory\Kind;
use Turnout\Pipeline\DomainError;

/** Only two memories of one kind are merged. */
final readonly class DifferentKinds implements DomainError
{
    public function __construct(public Kind $keep, public Kind $merge)
    {
    }
}
