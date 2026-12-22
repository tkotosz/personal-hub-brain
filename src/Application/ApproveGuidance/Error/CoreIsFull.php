<?php

declare(strict_types=1);

namespace App\Application\ApproveGuidance\Error;

use Turnout\Pipeline\DomainError;

/** The core memories in force would be too long together: every conversation starts with all of them. */
final readonly class CoreIsFull implements DomainError
{
    public function __construct(public int $length, public int $longest)
    {
    }
}
