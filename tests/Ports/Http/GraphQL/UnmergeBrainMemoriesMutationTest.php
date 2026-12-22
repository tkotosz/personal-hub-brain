<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\GetMemory\Data\WhichMemory;
use App\Application\GetMemory\GetMemory;
use App\Application\GetMemory\ReadModel\MemoryView;
use App\Application\Shared\Data\By;
use App\Application\Shared\Error\NotFound;
use App\Application\UnmergeMemories\Data\MergeToTakeBack;
use App\Application\UnmergeMemories\Data\Unmerged;
use App\Application\UnmergeMemories\Error\MergeTakenBack;
use App\Application\UnmergeMemories\Error\NotAMerge;
use App\Application\UnmergeMemories\UnmergeMemories;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use App\Tests\Support\TestRows;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** Port test of `Mutation.unmergeBrainMemories`: the input made into UnmergeMemories' command, the answers. */
final class UnmergeBrainMemoriesMutationTest extends TestCase
{
    private const string KEPT = 'owner/00000000-0000-7000-8000-000000000001';
    private const string BACK = 'owner/00000000-0000-7000-8000-000000000002';
    private const string MERGE = '00000000-0000-7000-8000-000000000008';
    private const string ACTION = '00000000-0000-7000-8000-000000000009';
    private const string MUTATION = 'mutation($input: UnmergeBrainMemoriesInput!) { unmergeBrainMemories('
        . 'input: $input) { memory { id } actionId userErrors { path code message } } }';

    public function testTheInputIsTheCommandByTheOwner(): void
    {
        $unmerge = StandIn::giving(self::unmerged());

        GraphQLPort::send(GraphQLPort::query(self::MUTATION, ['input' => [
            'actionId' => self::MERGE,
            'context' => 'the phone',
            'reason' => 'a mistake',
        ]]), [UnmergeMemories::class => $unmerge]);

        self::assertEquals(
            new MergeToTakeBack(new By(Maker::Owner, 'the phone', 'a mistake'), self::MERGE),
            $unmerge->received(),
        );
    }

    public function testTheMemoryBroughtBackIsReadWithTheActionToUndoItBy(): void
    {
        $get = StandIn::giving(new MemoryView(GraphQLPort::memory(self::BACK), [], [], [], [], null, [], 0));

        $answer = GraphQLPort::send(
            GraphQLPort::query(self::MUTATION, ['input' => ['actionId' => self::MERGE]]),
            [UnmergeMemories::class => StandIn::giving(self::unmerged()), GetMemory::class => $get],
        );

        self::assertEquals(new WhichMemory(Maker::Owner, self::BACK), $get->received());
        self::assertSame(['data' => ['unmergeBrainMemories' => [
            'memory' => ['id' => self::BACK],
            'actionId' => self::ACTION,
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    /** @return iterable<string, array{object, array<string, mixed>}> */
    public static function refusals(): iterable
    {
        yield 'a value that cannot be' => [
            new InvalidValue('action_id', 'is not a UUID'),
            ['path' => ['input', 'actionId'], 'code' => 'INVALID_VALUE', 'message' => 'actionId is not a UUID'],
        ];
        yield 'an action that does not exist' => [
            new NotFound('action', self::MERGE),
            ['path' => null, 'code' => 'NOT_FOUND', 'message' => 'There is no action ' . self::MERGE . '.'],
        ];
        yield 'an action that is no merge' => [
            new NotAMerge(TestRows::id(self::MERGE)),
            [
                'path' => null,
                'code' => 'NOT_A_MERGE',
                'message' => 'The action ' . self::MERGE . ' is not a merge of two memories: undo it instead.',
            ],
        ];
        yield 'a merge taken back before' => [
            new MergeTakenBack(TestRows::id(self::MERGE)),
            [
                'path' => null,
                'code' => 'ALREADY_TAKEN_BACK',
                'message' => 'The merge ' . self::MERGE . ' was taken back before (undone or unmerged): the memory'
                    . ' merged away is back.',
            ],
        ];
        yield 'a row changed meanwhile' => [
            new ChangedMeanwhile([]),
            [
                'path' => null,
                'code' => 'CHANGED_MEANWHILE',
                'message' => 'Something it changes was changed meanwhile: read it again and try again.',
            ],
        ];
    }

    /** @param array<string, mixed> $userError */
    #[DataProvider('refusals')]
    public function testARefusalIsAUserError(object $refusal, array $userError): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::MUTATION, ['input' => ['actionId' => self::MERGE]]),
            [UnmergeMemories::class => StandIn::giving($refusal)],
        );

        self::assertSame(['data' => ['unmergeBrainMemories' => [
            'memory' => null,
            'actionId' => null,
            'userErrors' => [$userError],
        ]]], Responses::json($answer));
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::MUTATION, ['input' => ['actionId' => self::MERGE]]),
            [UnmergeMemories::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'RecordUnmerge'))],
        );

        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    private static function unmerged(): Unmerged
    {
        return new Unmerged(
            TestRows::id(self::MERGE),
            GraphQLPort::ref(self::KEPT),
            GraphQLPort::ref(self::BACK),
            TestRows::id(self::ACTION),
        );
    }
}
