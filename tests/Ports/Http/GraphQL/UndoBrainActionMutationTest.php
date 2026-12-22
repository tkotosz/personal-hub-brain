<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\Shared\Data\By;
use App\Application\Shared\Error\NotFound;
use App\Application\UndoAction\Data\ActionToUndo;
use App\Application\UndoAction\Data\Undone;
use App\Application\UndoAction\Error\AlreadyUndone;
use App\Application\UndoAction\Error\UndoBlocked;
use App\Application\UndoAction\UndoAction;
use App\Domain\ChangeLog\Action;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\ChangeLog\RecordedAction;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use App\Tests\Support\TestRows;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** Port tests of `undoBrainAction`: the input as the command by the caller, the result and each refusal answered. */
final class UndoBrainActionMutationTest extends TestCase
{
    private const string ACTION = '00000000-0000-7000-8000-000000000001';
    private const string UNDO = '00000000-0000-7000-8000-000000000002';
    private const string LATER = '00000000-0000-7000-8000-000000000003';
    private const string MUTATION = 'mutation($input: UndoBrainActionInput!) { undoBrainAction(input: $input) '
        . '{ actionId undone { id madeBy reason context at undoes undoneBy changedRows } '
        . 'userErrors { path code message } } }';

    public function testTheInputIsTheCommandByTheOwner(): void
    {
        $undo = StandIn::giving(self::undone());

        GraphQLPort::send(GraphQLPort::query(self::MUTATION, ['input' => [
            'actionId' => self::ACTION,
            'context' => 'the phone',
            'reason' => 'a mistake',
        ]]), [UndoAction::class => $undo]);

        self::assertEquals(
            new ActionToUndo(new By(Maker::Owner, 'the phone', 'a mistake'), self::ACTION),
            $undo->received(),
        );
    }

    public function testTheUndoIsTheActionToUndoItByAndTheActionTakenBackIsShown(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::MUTATION, ['input' => ['actionId' => self::ACTION]]),
            [UndoAction::class => StandIn::giving(self::undone())],
        );

        self::assertSame(['data' => ['undoBrainAction' => [
            'actionId' => self::UNDO,
            'undone' => [
                'id' => self::ACTION,
                'madeBy' => 'OWNER',
                'reason' => 'change note "Water meter": title',
                'context' => null,
                'at' => '2026-12-20T14:00:00.000Z',
                'undoes' => null,
                'undoneBy' => self::UNDO,
                'changedRows' => 1,
            ],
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
            new NotFound('action', self::ACTION),
            ['path' => null, 'code' => 'NOT_FOUND', 'message' => 'There is no action ' . self::ACTION . '.'],
        ];
        yield 'an action undone before' => [
            new AlreadyUndone(TestRows::id(self::ACTION), TestRows::id(self::UNDO)),
            [
                'path' => null,
                'code' => 'ALREADY_UNDONE',
                'message' => 'The action ' . self::ACTION . ' was undone before, by ' . self::UNDO
                    . ': undo that to bring it back.',
            ],
        ];
        yield 'later actions in the way' => [
            new UndoBlocked([
                self::action(self::UNDO, 'change note "Gas meter": title'),
                self::action(self::LATER, 'add a note to "Water meter"'),
            ]),
            [
                'path' => null,
                'code' => 'UNDO_BLOCKED',
                'message' => 'Later actions changed what it changed, point at a memory it made, or added again what it'
                    . ' removed; undo them first, newest first: ' . self::UNDO . ' (change note "Gas meter": title), '
                    . self::LATER . ' (add a note to "Water meter").',
            ],
        ];
        yield 'rows changed meanwhile' => [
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
            GraphQLPort::query(self::MUTATION, ['input' => ['actionId' => self::ACTION]]),
            [UndoAction::class => StandIn::giving($refusal)],
        );

        self::assertSame(['data' => ['undoBrainAction' => [
            'actionId' => null,
            'undone' => null,
            'userErrors' => [$userError],
        ]]], Responses::json($answer));
    }

    public function testAStoreThatIsDownIsAGraphQlError(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::MUTATION, ['input' => ['actionId' => self::ACTION]]),
            [UndoAction::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'RecordUndo'))],
        );

        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    private static function undone(): Undone
    {
        return new Undone(
            new RecordedAction(
                self::action(self::ACTION, 'change note "Water meter": title'),
                [RowChange::add(Table::Memories, TestRows::memory(TestRows::id(self::ACTION)))],
                TestRows::id(self::UNDO),
            ),
            TestRows::id(self::UNDO),
        );
    }

    private static function action(string $id, string $reason): Action
    {
        return new Action(
            TestRows::id($id),
            Maker::Owner,
            $reason,
            null,
            new DateTimeImmutable('2026-12-20T14:00:00Z'),
            null,
        );
    }
}
