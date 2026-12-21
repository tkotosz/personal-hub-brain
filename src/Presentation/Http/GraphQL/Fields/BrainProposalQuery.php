<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\GetProposal\Data\WhichProposal;
use App\Application\GetProposal\GetProposal;
use App\Application\Shared\Error\NotFound;
use App\Domain\Intake\Candidate;
use App\Presentation\Http\GraphQL\Arguments;
use App\Presentation\Http\GraphQL\ProposalShapes;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** `Query.brainProposal(proposalId)`: GetProposal; null for a proposal id nothing was proposed under. */
final readonly class BrainProposalQuery
{
    public function __construct(private Pipelines $pipelines)
    {
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>|null
     */
    public function __invoke(array $args): ?array
    {
        $candidate = $this->pipelines->run(
            GetProposal::class,
            new WhichProposal(Arguments::string($args, 'proposalId') ?? ''),
        );

        return match (true) {
            $candidate instanceof Candidate => ProposalShapes::of($candidate),
            $candidate instanceof NotFound => null,
            $candidate instanceof BrokenPipe => throw new RuntimeException(
                'The proposal could not be read',
                0,
                $candidate->exception,
            ),
        };
    }
}
