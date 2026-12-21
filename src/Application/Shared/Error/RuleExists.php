<?php

declare(strict_types=1);

namespace App\Application\Shared\Error;

use App\Domain\Intake\FilterRule;
use Turnout\Pipeline\DomainError;

/** A filter rule for the same service, kind, sender and subject is kept already. */
final readonly class RuleExists implements DomainError
{
    public function __construct(public FilterRule $existing)
    {
    }
}
