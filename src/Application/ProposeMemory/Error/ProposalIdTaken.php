<?php

declare(strict_types=1);

namespace App\Application\ProposeMemory\Error;

use Turnout\Pipeline\DomainError;

/** The proposal id was already used with other contents: a retry says the same, a new proposal has a new id. */
final readonly class ProposalIdTaken implements DomainError
{
    public function __construct(public string $proposalId)
    {
    }
}
