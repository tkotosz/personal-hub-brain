<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\GetMemory\Data\WhichMemory;
use App\Application\GetMemory\GetMemory;
use App\Application\GetMemory\ReadModel\MemoryView;
use App\Application\MergeMemories\Data\MemoriesToMerge;
use App\Application\MergeMemories\Data\Merged;
use App\Application\MergeMemories\Data\MergeSummary;
use App\Application\MergeMemories\Error\BothLed;
use App\Application\MergeMemories\Error\DifferentKinds;
use App\Application\MergeMemories\Error\DifferentMinds;
use App\Application\MergeMemories\Error\KeepTheLed;
use App\Application\MergeMemories\Error\SameMemory;
use App\Application\MergeMemories\MergeMemories;
use App\Application\Shared\Data\By;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Maker;
use App\Tests\Support\TestRows;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** Port test of `Mutation.mergeBrainMemories`: the input made into MergeMemories' command, the answers. */
final class MergeBrainMemoriesMutationTest extends TestCase
{
    private const string KEPT = 'owner/00000000-0000-7000-8000-000000000001';
    private const string MERGED = 'owner/00000000-0000-7000-8000-000000000002';
    private const string CLAUDES = 'claude/00000000-0000-7000-8000-000000000003';
    private const string ACTION = '00000000-0000-7000-8000-000000000009';
    private const string MUTATION = 'mutation($input: MergeBrainMemoriesInput!) { mergeBrainMemories(input: $input) '
        . '{ memory { id } actionId summary { movedNotes movedReferences movedAliases movedLinks pointingAtKept '
        . 'filled dropped } userErrors { path code message } } }';

    public function testTheInputIsTheCommandByTheOwner(): void
    {
        $merge = StandIn::giving(self::merged(self::ACTION));

        GraphQLPort::send(GraphQLPort::query(self::MUTATION, ['input' => [
            'memoryId' => self::MERGED,
            'intoId' => self::KEPT,
            'context' => 'the phone',
            'reason' => 'the same meter',
        ]]), [MergeMemories::class => $merge]);

        self::assertEquals(
            new MemoriesToMerge(new By(Maker::Owner, 'the phone', 'the same meter'), self::KEPT, self::MERGED, false),
            $merge->received(),
        );
    }

    public function testAPreviewIsAPreviewCommand(): void
    {
        $merge = StandIn::giving(self::merged(null));

        GraphQLPort::send(GraphQLPort::query(self::MUTATION, ['input' => [
            'memoryId' => self::MERGED,
            'intoId' => self::KEPT,
            'preview' => true,
        ]]), [MergeMemories::class => $merge]);

        self::assertEquals(
            new MemoriesToMerge(new By(Maker::Owner), self::KEPT, self::MERGED, true),
            $merge->received(),
        );
    }

    public function testTheMemoryKeptIsReadWithTheActionAndTheSummary(): void
    {
        $get = StandIn::giving(self::view());

        $answer = GraphQLPort::send(GraphQLPort::query(
            self::MUTATION,
            ['input' => ['memoryId' => self::MERGED, 'intoId' => self::KEPT]],
        ), [MergeMemories::class => StandIn::giving(self::merged(self::ACTION)), GetMemory::class => $get]);

        self::assertEquals(new WhichMemory(Maker::Owner, self::KEPT), $get->received());
        self::assertSame(['data' => ['mergeBrainMemories' => [
            'memory' => ['id' => self::KEPT],
            'actionId' => self::ACTION,
            'summary' => [
                'movedNotes' => 2,
                'movedReferences' => 1,
                'movedAliases' => 3,
                'movedLinks' => 4,
                'pointingAtKept' => 5,
                'filled' => ['why'],
                'dropped' => ['link related between the two'],
            ],
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    public function testAPreviewHasNoAction(): void
    {
        $answer = GraphQLPort::send(GraphQLPort::query(
            self::MUTATION,
            ['input' => ['memoryId' => self::MERGED, 'intoId' => self::KEPT, 'preview' => true]],
        ), [
            MergeMemories::class => StandIn::giving(self::merged(null)),
            GetMemory::class => StandIn::giving(self::view()),
        ]);

        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertIsArray($json['data']);
        self::assertIsArray($json['data']['mergeBrainMemories']);
        self::assertNull($json['data']['mergeBrainMemories']['actionId']);
        self::assertSame(['id' => self::KEPT], $json['data']['mergeBrainMemories']['memory']);
    }

    /** @return iterable<string, array{object, array<string, mixed>}> */
    public static function refusals(): iterable
    {
        yield 'a value that cannot be' => [
            new InvalidValue('into', 'is not a memory: mind/id, as owner/<id>'),
            [
                'path' => ['input', 'intoId'],
                'code' => 'INVALID_VALUE',
                'message' => 'intoId is not a memory: mind/id, as owner/<id>',
            ],
        ];
        yield 'the memory merged, as a value that cannot be' => [
            new InvalidValue('memory', 'is not a memory: mind/id, as owner/<id>'),
            [
                'path' => ['input', 'memoryId'],
                'code' => 'INVALID_VALUE',
                'message' => 'memoryId is not a memory: mind/id, as owner/<id>',
            ],
        ];
        yield 'something that is not there' => [
            new NotFound('memory', self::MERGED),
            ['path' => null, 'code' => 'NOT_FOUND', 'message' => 'There is no memory ' . self::MERGED . '.'],
        ];
        yield 'a deleted memory' => [
            new MemoryIsDeleted(GraphQLPort::ref(self::MERGED)),
            [
                'path' => null,
                'code' => 'MEMORY_DELETED',
                'message' => 'The memory ' . self::MERGED . ' is deleted: nothing of it changes until it is restored.',
            ],
        ];
        yield 'one memory twice' => [
            new SameMemory(GraphQLPort::ref(self::KEPT)),
            [
                'path' => null,
                'code' => 'SAME_MEMORY',
                'message' => 'The memory ' . self::KEPT . " can't be merged into itself.",
            ],
        ];
        yield 'two kinds' => [
            new DifferentKinds(Kind::Note, Kind::Topic),
            [
                'path' => null,
                'code' => 'DIFFERENT_KINDS',
                'message' => 'A note and a topic are two kinds: only two memories of one kind are merged.',
            ],
        ];
        yield 'two minds' => [
            new DifferentMinds(GraphQLPort::ref(self::KEPT), GraphQLPort::ref(self::CLAUDES)),
            [
                'path' => null,
                'code' => 'DIFFERENT_MINDS',
                'message' => 'The memories ' . self::KEPT . ' and claude/00000000-0000-7000-8000-000000000003 are in'
                    . ' two minds: only two memories of one mind are merged.',
            ],
        ];
        yield 'two the service leads' => [
            new BothLed('activities'),
            [
                'path' => null,
                'code' => 'BOTH_LED',
                'message' => 'Both memories are led by the activities service: they are two things there, not one.',
            ],
        ];
        yield 'the one to keep is the other' => [
            new KeepTheLed(GraphQLPort::ref(self::MERGED), 'activities'),
            [
                'path' => null,
                'code' => 'KEEP_THE_LED',
                'message' => 'Keep the memory ' . self::MERGED . ', which the activities service leads: its fields'
                    . ' follow the service. Merge the other one into it.',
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
        $answer = GraphQLPort::send(GraphQLPort::query(
            self::MUTATION,
            ['input' => ['memoryId' => self::MERGED, 'intoId' => self::KEPT]],
        ), [MergeMemories::class => StandIn::giving($refusal)]);

        self::assertSame(['data' => ['mergeBrainMemories' => [
            'memory' => null,
            'actionId' => null,
            'summary' => null,
            'userErrors' => [$userError],
        ]]], Responses::json($answer));
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        $answer = GraphQLPort::send(GraphQLPort::query(
            self::MUTATION,
            ['input' => ['memoryId' => self::MERGED, 'intoId' => self::KEPT]],
        ), [MergeMemories::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'RecordMerge'))]);

        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    private static function merged(?string $action): Merged
    {
        return new Merged(
            new MergeSummary(
                GraphQLPort::ref(self::KEPT),
                'Water meter',
                GraphQLPort::ref(self::MERGED),
                'Vízóra',
                2,
                ['https://example.com/meter'],
                3,
                4,
                5,
                ['link related between the two'],
                ['why'],
            ),
            $action === null ? null : TestRows::id($action),
        );
    }

    private static function view(): MemoryView
    {
        return new MemoryView(GraphQLPort::memory(self::KEPT), [], [], [], [], null, [], 0);
    }
}
