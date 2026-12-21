<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\ProposeMemory\Data\MemoryProposal;
use App\Application\ProposeMemory\Error\ProposalIdTaken;
use App\Application\ProposeMemory\ProposeMemory;
use App\Domain\Intake\Candidate;
use App\Domain\Memory\InvalidValue;
use App\Presentation\Http\GraphQL\Arguments;
use App\Presentation\Http\GraphQL\ProposalShapes;
use App\Presentation\Http\GraphQL\UserErrors;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** `Mutation.proposeBrainMemory(input)`: ProposeMemory; the receipt, or what is refused. */
final readonly class ProposeBrainMemoryMutation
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
        $input = Arguments::input($args);
        $source = Arguments::input($input, 'source');
        $receipt = $this->pipelines->run(ProposeMemory::class, new MemoryProposal(
            Arguments::string($input, 'proposalId') ?? '',
            Arguments::string($source, 'service') ?? '',
            Arguments::string($source, 'recordId') ?? '',
            Arguments::enum($input, 'change') ?? '',
            Arguments::enum($input, 'kind') ?? '',
            title: Arguments::string($input, 'title'),
            happenedFrom: Arguments::string($input, 'happenedFrom'),
            happenedTo: Arguments::string($input, 'happenedTo'),
            happenedShape: Arguments::geoJson($input, 'happenedShape'),
            properties: $input['properties'] ?? null,
            smallCopy: $input['smallCopy'] ?? null,
            aliases: $input['aliases'] ?? null,
            evidence: Arguments::string($input, 'evidence'),
        ));

        return match (true) {
            $receipt instanceof Candidate => ['proposal' => ProposalShapes::of($receipt), 'userErrors' => []],
            $receipt instanceof InvalidValue, $receipt instanceof ProposalIdTaken => [
                'proposal' => null,
                'userErrors' => UserErrors::of($receipt),
            ],
            $receipt instanceof BrokenPipe => throw new RuntimeException(
                'The proposal could not be kept',
                0,
                $receipt->exception,
            ),
        };
    }
}
