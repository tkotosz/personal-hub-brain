<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\AddReference\AddReference;
use App\Application\GetMemory\Data\WhichMemory;
use App\Application\GetMemory\GetMemory;
use App\Application\GetMemory\ReadModel\MemoryView;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Data\ReferenceToAdd;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Error\ReferenceTaken;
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

/** Port test of `Mutation.addBrainReference`: the input made into AddReference's command, the answers. */
final class AddBrainReferenceMutationTest extends TestCase
{
    private const string MEMORY = 'owner/00000000-0000-7000-8000-000000000001';
    private const string REFERENCE = 'owner/00000000-0000-7000-8000-000000000006';
    private const string ACTION = '00000000-0000-7000-8000-000000000009';

    public function testTheInputIsTheCommandByTheOwner(): void
    {
        $stand = StandIn::giving(self::recorded());

        GraphQLPort::send(GraphQLPort::query(
            'mutation($input: AddBrainReferenceInput!) { addBrainReference(input: $input) '
            . '{ actionId } }',
            ['input' => self::input()],
        ), [AddReference::class => $stand]);

        self::assertEquals(new ReferenceToAdd(
            new By(Maker::Owner, 'the phone', 'it is the same ride'),
            self::MEMORY,
            'hub://activities/123',
            ['title' => 'Ride'],
        ), $stand->received());
    }

    public function testTheMemoryIsReadWithTheActionToUndoItBy(): void
    {
        $get = StandIn::giving(self::view());

        $answer = GraphQLPort::send(GraphQLPort::query(
            'mutation($input: AddBrainReferenceInput!) { addBrainReference(input: $input) '
            . '{ memory { id } actionId userErrors { code } } }',
            ['input' => self::input()],
        ), [AddReference::class => StandIn::giving(self::recorded()), GetMemory::class => $get]);

        self::assertEquals(new WhichMemory(self::MEMORY), $get->received());
        self::assertSame(['data' => ['addBrainReference' => [
            'memory' => ['id' => self::MEMORY],
            'actionId' => self::ACTION,
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    /** @return iterable<string, array{object, array<string, mixed>}> */
    public static function refusals(): iterable
    {
        yield 'a value that cannot be' => [
            new InvalidValue('address', 'is not an address: scheme:rest, as hub://activities/123'),
            [
                'path' => ['input', 'address'],
                'code' => 'INVALID_VALUE',
                'message' => 'address is not an address: scheme:rest, as hub://activities/123',
            ],
        ];
        yield 'something that is not there' => [
            new NotFound('memory', self::REFERENCE),
            ['path' => null, 'code' => 'NOT_FOUND', 'message' => 'There is no memory ' . self::REFERENCE . '.'],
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
        yield 'an address another memory has' => [
            new ReferenceTaken('hub://activities/123', GraphQLPort::ref(self::MEMORY)),
            [
                'path' => ['input', 'address'],
                'code' => 'REFERENCE_TAKEN',
                'message' => 'The address hub://activities/123 is already a reference of the memory '
                    . self::MEMORY . ': an address belongs to one memory at most.',
            ],
        ];
    }

    /** @param array<string, mixed> $userError */
    #[DataProvider('refusals')]
    public function testARefusalIsAUserError(object $refusal, array $userError): void
    {
        $answer = GraphQLPort::send(GraphQLPort::query(
            'mutation($input: AddBrainReferenceInput!) { addBrainReference(input: $input) '
            . '{ memory { id } actionId userErrors { path code message } } }',
            ['input' => self::input()],
        ), [AddReference::class => StandIn::giving($refusal)]);

        self::assertSame(['data' => ['addBrainReference' => [
            'memory' => null,
            'actionId' => null,
            'userErrors' => [$userError],
        ]]], Responses::json($answer));
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        $answer = GraphQLPort::send(GraphQLPort::query(
            'mutation($input: AddBrainReferenceInput!) { addBrainReference(input: $input) '
            . '{ actionId } }',
            ['input' => self::input()],
        ), [AddReference::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'AddReference'))]);

        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    public function testTheSmallCopyIsEmptyWhenLeftOut(): void
    {
        $stand = StandIn::giving(self::recorded());

        GraphQLPort::send(GraphQLPort::query(
            'mutation { addBrainReference(input: {memoryId: "' . self::MEMORY . '", address: "https://example.com"}) '
            . '{ actionId } }',
        ), [AddReference::class => $stand]);

        self::assertEquals(
            new ReferenceToAdd(new By(Maker::Owner), self::MEMORY, 'https://example.com', []),
            $stand->received(),
        );
    }

    /** @return array<string, mixed> */
    private static function input(): array
    {
        return [
            'memoryId' => self::MEMORY,
            'address' => 'hub://activities/123',
            'smallCopy' => ['title' => 'Ride'],
            'context' => 'the phone',
            'reason' => 'it is the same ride',
        ];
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
