<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\GetMemory\Data\WhichMemory;
use App\Application\GetMemory\GetMemory;
use App\Application\GetMemory\ReadModel\MemoryView;
use App\Application\RemoveReference\Data\ReferenceToRemove;
use App\Application\RemoveReference\Error\LeadingReference;
use App\Application\RemoveReference\RemoveReference;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\Recorded;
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

/** Port test of `Mutation.removeBrainReference`: the input made into RemoveReference's command, the answers. */
final class RemoveBrainReferenceMutationTest extends TestCase
{
    private const string MEMORY = 'owner/00000000-0000-7000-8000-000000000001';
    private const string REFERENCE = 'owner/00000000-0000-7000-8000-000000000006';
    private const string ACTION = '00000000-0000-7000-8000-000000000009';

    public function testTheInputIsTheCommandByTheOwner(): void
    {
        $stand = StandIn::giving(self::recorded());

        GraphQLPort::send(GraphQLPort::query(
            'mutation($input: RemoveBrainReferenceInput!) { removeBrainReference(input: $input) '
            . '{ actionId } }',
            ['input' => ['referenceId' => self::REFERENCE, 'context' => 'the phone']],
        ), [RemoveReference::class => $stand]);

        self::assertEquals(
            new ReferenceToRemove(new By(Maker::Owner, 'the phone'), self::REFERENCE),
            $stand->received(),
        );
    }

    public function testTheMemoryIsReadWithTheActionToUndoItBy(): void
    {
        $get = StandIn::giving(self::view());

        $answer = GraphQLPort::send(GraphQLPort::query(
            'mutation($input: RemoveBrainReferenceInput!) { removeBrainReference(input: $input) '
            . '{ memory { id } actionId userErrors { code } } }',
            ['input' => ['referenceId' => self::REFERENCE, 'context' => 'the phone']],
        ), [RemoveReference::class => StandIn::giving(self::recorded()), GetMemory::class => $get]);

        self::assertEquals(new WhichMemory(Maker::Owner, self::MEMORY), $get->received());
        self::assertSame(['data' => ['removeBrainReference' => [
            'memory' => ['id' => self::MEMORY],
            'actionId' => self::ACTION,
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    /** @return iterable<string, array{object, array<string, mixed>}> */
    public static function refusals(): iterable
    {
        yield 'a value that cannot be' => [
            new InvalidValue('reference_id', 'is not a memory: mind/id, as owner/<id>'),
            [
                'path' => ['input', 'referenceId'],
                'code' => 'INVALID_VALUE',
                'message' => 'referenceId is not a memory: mind/id, as owner/<id>',
            ],
        ];
        yield 'something that is not there' => [
            new NotFound('reference', self::REFERENCE),
            ['path' => null, 'code' => 'NOT_FOUND', 'message' => 'There is no reference ' . self::REFERENCE . '.'],
        ];
        yield 'a deleted memory' => [
            new MemoryIsDeleted(GraphQLPort::ref(self::MEMORY)),
            [
                'path' => null,
                'code' => 'MEMORY_DELETED',
                'message' => 'The memory ' . self::MEMORY . ' is deleted: nothing of it changes until it is restored.',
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
        yield 'the reference its service finds the memory by' => [
            new LeadingReference('hub://activities/123', Kind::Activity, 'activities'),
            [
                'path' => null,
                'code' => 'LEADING_REFERENCE',
                'message' => 'hub://activities/123 is how the activities service finds this activity: it stays '
                    . '(it is marked gone when the activities service deletes it).',
            ],
        ];
    }

    /** @param array<string, mixed> $userError */
    #[DataProvider('refusals')]
    public function testARefusalIsAUserError(object $refusal, array $userError): void
    {
        $answer = GraphQLPort::send(GraphQLPort::query(
            'mutation($input: RemoveBrainReferenceInput!) { removeBrainReference(input: $input) '
            . '{ memory { id } actionId userErrors { path code message } } }',
            ['input' => ['referenceId' => self::REFERENCE, 'context' => 'the phone']],
        ), [RemoveReference::class => StandIn::giving($refusal)]);

        self::assertSame(['data' => ['removeBrainReference' => [
            'memory' => null,
            'actionId' => null,
            'userErrors' => [$userError],
        ]]], Responses::json($answer));
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        $answer = GraphQLPort::send(GraphQLPort::query(
            'mutation($input: RemoveBrainReferenceInput!) { removeBrainReference(input: $input) '
            . '{ actionId } }',
            ['input' => ['referenceId' => self::REFERENCE, 'context' => 'the phone']],
        ), [RemoveReference::class => StandIn::giving(
            new BrokenPipe(new RuntimeException('down'), 'RemoveReference'),
        )]);

        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    private static function recorded(): Recorded
    {
        return new Recorded(self::REFERENCE, TestRows::id(self::ACTION), self::MEMORY);
    }

    private static function view(): MemoryView
    {
        return new MemoryView(GraphQLPort::memory(self::MEMORY), [], [], [], [], null, [], 0);
    }
}
