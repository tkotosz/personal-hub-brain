<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\GetMemory\Data\WhichMemory;
use App\Application\GetMemory\GetMemory;
use App\Application\GetMemory\ReadModel\MemoryView;
use App\Application\MarkReference\Data\ReferenceMark;
use App\Application\MarkReference\MarkReference;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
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

/** Port test of `Mutation.markBrainReference`: the input made into MarkReference's command, the answers. */
final class MarkBrainReferenceMutationTest extends TestCase
{
    private const string MEMORY = 'owner/00000000-0000-7000-8000-000000000001';
    private const string REFERENCE = 'owner/00000000-0000-7000-8000-000000000006';
    private const string ACTION = '00000000-0000-7000-8000-000000000009';

    public function testTheInputIsTheCommandByTheOwner(): void
    {
        $stand = StandIn::giving(self::recorded());

        GraphQLPort::send(GraphQLPort::query(
            'mutation($input: MarkBrainReferenceInput!) { markBrainReference(input: $input) '
            . '{ actionId } }',
            ['input' => ['referenceId' => self::REFERENCE, 'mark' => 'BROKEN', 'since' => '2026-12-01T10:00:00Z',
                'context' => 'the phone', 'reason' => 'it no longer opens']],
        ), [MarkReference::class => $stand]);

        self::assertEquals(new ReferenceMark(
            new By(Maker::Owner, 'the phone', 'it no longer opens'),
            self::REFERENCE,
            'broken',
            '2026-12-01T10:00:00Z',
        ), $stand->received());
    }

    public function testTheMemoryIsReadWithTheActionToUndoItBy(): void
    {
        $get = StandIn::giving(self::view());

        $answer = GraphQLPort::send(GraphQLPort::query(
            'mutation($input: MarkBrainReferenceInput!) { markBrainReference(input: $input) '
            . '{ memory { id } actionId userErrors { code } } }',
            ['input' => ['referenceId' => self::REFERENCE, 'mark' => 'BROKEN', 'since' => '2026-12-01T10:00:00Z',
                'context' => 'the phone', 'reason' => 'it no longer opens']],
        ), [MarkReference::class => StandIn::giving(self::recorded()), GetMemory::class => $get]);

        self::assertEquals(new WhichMemory(Maker::Owner, self::MEMORY), $get->received());
        self::assertSame(['data' => ['markBrainReference' => [
            'memory' => ['id' => self::MEMORY],
            'actionId' => self::ACTION,
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    /** @return iterable<string, array{object, array<string, mixed>}> */
    public static function refusals(): iterable
    {
        yield 'a value that cannot be' => [
            new InvalidValue('since', 'is not a date and time in ISO 8601'),
            [
                'path' => ['input', 'since'],
                'code' => 'INVALID_VALUE',
                'message' => 'since is not a date and time in ISO 8601',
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
    }

    /** @param array<string, mixed> $userError */
    #[DataProvider('refusals')]
    public function testARefusalIsAUserError(object $refusal, array $userError): void
    {
        $answer = GraphQLPort::send(GraphQLPort::query(
            'mutation($input: MarkBrainReferenceInput!) { markBrainReference(input: $input) '
            . '{ memory { id } actionId userErrors { path code message } } }',
            ['input' => ['referenceId' => self::REFERENCE, 'mark' => 'BROKEN', 'since' => '2026-12-01T10:00:00Z',
                'context' => 'the phone', 'reason' => 'it no longer opens']],
        ), [MarkReference::class => StandIn::giving($refusal)]);

        self::assertSame(['data' => ['markBrainReference' => [
            'memory' => null,
            'actionId' => null,
            'userErrors' => [$userError],
        ]]], Responses::json($answer));
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        $answer = GraphQLPort::send(GraphQLPort::query(
            'mutation($input: MarkBrainReferenceInput!) { markBrainReference(input: $input) '
            . '{ actionId } }',
            ['input' => ['referenceId' => self::REFERENCE, 'mark' => 'BROKEN', 'since' => '2026-12-01T10:00:00Z',
                'context' => 'the phone', 'reason' => 'it no longer opens']],
        ), [MarkReference::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'MarkReference'))]);

        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    public function testTheMarkIsGoneAndSinceIsNowWhenLeftOut(): void
    {
        $stand = StandIn::giving(self::recorded());

        GraphQLPort::send(GraphQLPort::query(
            'mutation { markBrainReference(input: {referenceId: "' . self::REFERENCE . '", mark: GONE}) '
            . '{ actionId } }',
        ), [MarkReference::class => $stand]);

        self::assertEquals(
            new ReferenceMark(new By(Maker::Owner), self::REFERENCE, 'gone', null),
            $stand->received(),
        );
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
