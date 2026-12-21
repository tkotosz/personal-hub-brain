<?php

declare(strict_types=1);

namespace App\Domain\Memory;

use Turnout\Pipeline\DomainError;

/** A value given for a field that it can't hold: which field, and why. */
final readonly class InvalidValue implements DomainError
{
    public function __construct(public string $field, public string $problem)
    {
    }
}
