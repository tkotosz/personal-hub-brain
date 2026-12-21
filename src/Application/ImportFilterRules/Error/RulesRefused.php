<?php

declare(strict_types=1);

namespace App\Application\ImportFilterRules\Error;

use Turnout\Pipeline\DomainError;

/** Rules in the file that can't be imported, each problem said with the rule it is about; none is imported. */
final readonly class RulesRefused implements DomainError
{
    /** @param non-empty-list<string> $problems */
    public function __construct(public array $problems)
    {
    }
}
