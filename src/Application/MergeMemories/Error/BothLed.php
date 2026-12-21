<?php

declare(strict_types=1);

namespace App\Application\MergeMemories\Error;

use Turnout\Pipeline\DomainError;

/** Both memories hold a reference of their kind's leading service: they are two things there (two activities the activities service leads are two rides), not one. */
final readonly class BothLed implements DomainError
{
    public function __construct(public string $service)
    {
    }
}
