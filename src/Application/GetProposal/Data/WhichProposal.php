<?php

declare(strict_types=1);

namespace App\Application\GetProposal\Data;

/** The proposal to read, by its id. */
final readonly class WhichProposal
{
    public function __construct(public string $proposalId)
    {
    }
}
