<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\VoteOnMemories\Data\MemoryVote;
use App\Application\VoteOnMemories\Data\VoteCounted;
use App\Application\VoteOnMemories\Data\VoteRefused;
use App\Application\VoteOnMemories\Data\VotesCast;
use App\Application\VoteOnMemories\Data\VotesToCast;
use App\Application\VoteOnMemories\Error\NotAVoter;
use App\Application\VoteOnMemories\VoteOnMemories;
use App\Domain\Memory\InvalidValue;
use App\Presentation\Http\GraphQL\Arguments;
use App\Presentation\Http\GraphQL\Caller;
use App\Presentation\Http\GraphQL\Client;
use App\Presentation\Http\GraphQL\CoreShapes;
use App\Presentation\Http\GraphQL\UserErrors;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** `Mutation.voteOnBrainMemories(input)`: VoteOnMemories, by the admin app (the owner) or an agent. */
final readonly class VoteOnBrainMemoriesMutation
{
    public function __construct(private Pipelines $pipelines, private Caller $caller)
    {
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function __invoke(array $args, Client $client): array
    {
        $cast = $this->pipelines->run(VoteOnMemories::class, new VotesToCast(
            $this->caller->surelyBy($client),
            array_map(static fn (array $vote): MemoryVote => new MemoryVote(
                Arguments::string($vote, 'memoryId') ?? '',
                ($vote['up'] ?? null) === true,
                Arguments::string($vote, 'reason'),
                is_int($vote['starting'] ?? null) ? $vote['starting'] : null,
            ), Arguments::inputs(Arguments::input($args), 'votes')),
        ));

        return match (true) {
            $cast instanceof VotesCast => [
                'counted' => array_map(static fn (VoteCounted $counted): array => [
                    'memoryId' => $counted->memory->asString(),
                    'score' => CoreShapes::points($counted->score),
                    'inCore' => $counted->inCore,
                ], $cast->counted),
                'userErrors' => array_merge(...array_map(self::refusal(...), $cast->refused)),
            ],
            $cast instanceof NotAVoter,
            $cast instanceof InvalidValue => ['counted' => [], 'userErrors' => UserErrors::of($cast)],
            $cast instanceof BrokenPipe => throw new RuntimeException(
                'The votes could not be cast',
                0,
                $cast->exception,
            ),
        };
    }

    /**
     * Why one vote can't count, its path naming the vote: input, votes, its index, then the field.
     *
     * @return list<array{path: list<string>, code: string, message: string}>
     */
    private static function refusal(VoteRefused $refused): array
    {
        return array_map(static fn (array $error): array => [
            ...$error,
            'path' => ['input', 'votes', (string) $refused->index, ...array_slice($error['path'] ?? [], 1)],
        ], UserErrors::of($refused->why));
    }
}
