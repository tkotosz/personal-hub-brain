<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\DryRunProposal\DryRunProposal;
use App\Domain\Intake\Decision;
use App\Domain\Memory\InvalidValue;
use App\Presentation\Http\GraphQL\ProposalShapes;
use App\Presentation\Http\GraphQL\UserErrors;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/**
 * `Query.brainDryRunProposal(input)`: DryRunProposal; what the intake would decide for the
 * proposal, checked as proposeBrainMemory checks it. Nothing is written.
 */
final readonly class BrainDryRunProposalQuery
{
    public function __construct(private Pipelines $pipelines)
    {
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function __invoke(array $args): array
    {
        $decision = $this->pipelines->run(DryRunProposal::class, ProposeBrainMemoryMutation::proposal($args));

        return match (true) {
            $decision instanceof Decision => ['dryRun' => ProposalShapes::dryRun($decision), 'userErrors' => []],
            $decision instanceof InvalidValue => ['dryRun' => null, 'userErrors' => UserErrors::of($decision)],
            $decision instanceof BrokenPipe => throw new RuntimeException(
                'The proposal could not be checked',
                0,
                $decision->exception,
            ),
        };
    }
}
