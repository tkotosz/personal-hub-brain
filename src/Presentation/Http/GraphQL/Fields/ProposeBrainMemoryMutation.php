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
        $receipt = $this->pipelines->run(ProposeMemory::class, self::proposal($args));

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

    /**
     * The `ProposeBrainMemoryInput` of a field's arguments (`input`) as the use cases' proposal;
     * brainDryRunProposal reads its input the same way.
     *
     * @param array<string, mixed> $args
     */
    public static function proposal(array $args): MemoryProposal
    {
        $input = Arguments::input($args);
        $source = Arguments::input($input, 'source');

        return new MemoryProposal(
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
        );
    }
}
