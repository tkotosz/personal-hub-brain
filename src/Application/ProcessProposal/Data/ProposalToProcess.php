<?php

declare(strict_types=1);

namespace App\Application\ProcessProposal\Data;

/** The proposal the brain announced it received (`brain.proposal.received`): the intake decides its candidate. */
final readonly class ProposalToProcess
{
    public function __construct(public string $proposalId)
    {
    }
}
