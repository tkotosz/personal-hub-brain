<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\Shared\Data\By;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\VoteOnMemories\Data\MemoryVote;
use App\Application\VoteOnMemories\Data\VoteCounted;
use App\Application\VoteOnMemories\Data\VoteRefused;
use App\Application\VoteOnMemories\Data\VotesCast;
use App\Application\VoteOnMemories\Data\VotesToCast;
use App\Application\VoteOnMemories\Error\CantBeInTheCore;
use App\Application\VoteOnMemories\Error\HasVotes;
use App\Application\VoteOnMemories\Error\NotAVoter;
use App\Application\VoteOnMemories\VoteOnMemories;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use App\Domain\Voting\Unfit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** Port test of `Mutation.voteOnBrainMemories`: who votes, the votes as the command, what counted and what not. */
final class VoteOnBrainMemoriesMutationTest extends TestCase
{
    private const string ID = 'owner/00000000-0000-7000-8000-000000000001';
    private const string MUTATION = 'mutation($input: VoteOnBrainMemoriesInput!) {'
        . ' voteOnBrainMemories(input: $input) { counted { memoryId score inCore }'
        . ' userErrors { path code message } } }';

    /** @return iterable<string, array{array<string, string>, Maker}> */
    public static function clients(): iterable
    {
        yield 'the admin app' => [['x-hub-client' => 'admin-app'], Maker::Owner];
        yield 'claude' => [['x-hub-client' => 'claude'], Maker::Claude];
        yield 'chatgpt' => [['x-hub-client' => 'chatgpt'], Maker::ChatGpt];
        yield 'gemini' => [['x-hub-client' => 'gemini'], Maker::Gemini];
        yield 'muse' => [['x-hub-client' => 'muse'], Maker::Muse];
        yield 'automations' => [['x-hub-client' => 'automations'], Maker::Automations];
        yield 'an unknown client' => [['x-hub-client' => 'someone'], Maker::System];
        yield 'none named' => [[], Maker::System];
    }

    /** @param array<string, string> $headers */
    #[DataProvider('clients')]
    public function testTheVotesAreTheCommandOfWhoeverAsks(array $headers, Maker $maker): void
    {
        $stand = StandIn::giving(new VotesCast([], []));

        GraphQLPort::send(GraphQLPort::query(self::MUTATION, ['input' => ['votes' => [
            ['memoryId' => self::ID, 'up' => true, 'reason' => 'it helped', 'starting' => 3],
            ['memoryId' => 'claude/2', 'up' => false],
        ]]], $headers), [VoteOnMemories::class => $stand]);

        self::assertEquals(new VotesToCast(new By($maker), [
            new MemoryVote(self::ID, true, 'it helped', 3),
            new MemoryVote('claude/2', false),
        ]), $stand->received());
    }

    public function testWhatCountedIsAnswered(): void
    {
        self::assertSame([
            'counted' => [['memoryId' => self::ID, 'score' => 1.99, 'inCore' => true]],
            'userErrors' => [],
        ], self::answer(new VotesCast([new VoteCounted(GraphQLPort::ref(self::ID), 1.98851, true)], [])));
    }

    public function testAVoteThatCantCountIsNamedByItsPlace(): void
    {
        $memory = GraphQLPort::ref(self::ID);
        $id = self::ID;

        self::assertSame(['counted' => [], 'userErrors' => [
            [
                'path' => ['input', 'votes', '0', 'reason'],
                'code' => 'INVALID_VALUE',
                'message' => 'reason is longer than 300 characters',
            ],
            [
                'path' => ['input', 'votes', '1'],
                'code' => 'NOT_FOUND',
                'message' => "There is no memory {$id}.",
            ],
            [
                'path' => ['input', 'votes', '2'],
                'code' => 'MEMORY_DELETED',
                'message' => "The memory {$id} is deleted: nothing of it changes until it is restored.",
            ],
            [
                'path' => ['input', 'votes', '3'],
                'code' => 'CANT_BE_IN_THE_CORE',
                'message' => "The memory {$id} can't be in the core: it is a rule or a skill, loaded when the owner"
                    . ' approved it.',
            ],
            [
                'path' => ['input', 'votes', '4'],
                'code' => 'CANT_BE_IN_THE_CORE',
                'message' => "The memory {$id} can't be in the core: it is a mail or was made from one.",
            ],
            [
                'path' => ['input', 'votes', '5', 'starting'],
                'code' => 'HAS_VOTES',
                'message' => "The memory {$id} has votes already: vote up or down.",
            ],
            [
                'path' => ['input', 'votes', '6', 'memoryId'],
                'code' => 'INVALID_VALUE',
                'message' => 'memoryId is not a memory',
            ],
        ]], self::answer(new VotesCast([], [
            new VoteRefused(0, new InvalidValue('reason', 'is longer than 300 characters')),
            new VoteRefused(1, new NotFound('memory', $id)),
            new VoteRefused(2, new MemoryIsDeleted($memory)),
            new VoteRefused(3, new CantBeInTheCore($memory, Unfit::Guides)),
            new VoteRefused(4, new CantBeInTheCore($memory, Unfit::FromMail)),
            new VoteRefused(5, new HasVotes($memory)),
            new VoteRefused(6, new InvalidValue('memory', 'is not a memory')),
        ])));
    }

    /** @return iterable<string, array{object, list<string>|null, string, string}> */
    public static function refusals(): iterable
    {
        yield 'not a voter' => [
            new NotAVoter(), null, 'NOT_A_VOTER', 'Only the owner (in the admin app) and the agents vote on memories.',
        ];
        yield 'too many' => [
            new InvalidValue('votes', 'are not 1 to 50'), ['input', 'votes'], 'INVALID_VALUE', 'votes are not 1 to 50',
        ];
    }

    /** @param list<string>|null $path */
    #[DataProvider('refusals')]
    public function testARefusalOfAllOfThemIsAUserError(
        object $refusal,
        ?array $path,
        string $code,
        string $message,
    ): void {
        self::assertSame([
            'counted' => [],
            'userErrors' => [['path' => $path, 'code' => $code, 'message' => $message]],
        ], self::answer($refusal));
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        self::assertNull(self::answer(new BrokenPipe(new RuntimeException('down'), 'VoteOnMemories')));
    }

    private static function answer(object $given): mixed
    {
        $json = Responses::json(GraphQLPort::send(
            GraphQLPort::query(self::MUTATION, ['input' => ['votes' => [['memoryId' => self::ID, 'up' => true]]]]),
            [VoteOnMemories::class => StandIn::giving($given)],
        ));
        self::assertIsArray($json);
        $data = $json['data'] ?? null;
        self::assertSame(!is_array($data), isset($json['errors']));

        return is_array($data) ? $data['voteOnBrainMemories'] ?? null : null;
    }
}
