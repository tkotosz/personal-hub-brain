<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\RecentActions\Data\PageOfActions;
use App\Application\RecentActions\ReadModel\ActionPage;
use App\Application\RecentActions\ReadModel\ActionSummary;
use App\Application\RecentActions\RecentActions;
use App\Domain\ChangeLog\Action;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use App\Tests\Support\TestRows;
use PersonalHub\Sdk\GraphQL\Connection;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Safe\DateTimeImmutable;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** Port tests of `brainActions`: the page asked for as the command, the page given as a connection, each refusal. */
final class BrainActionsQueryTest extends TestCase
{
    private const string FIRST = '00000000-0000-7000-8000-000000000001';
    private const string SECOND = '00000000-0000-7000-8000-000000000002';
    private const string QUERY = 'query($first: Int, $after: String) { brainActions(first: $first, after: $after)'
        . ' { nodes { id madeBy reason context at undoes undoneBy changedRows }'
        . ' pageInfo { hasNextPage endCursor } totalCount } }';

    public function testTheArgumentsAreThePageAsked(): void
    {
        $list = StandIn::giving(new ActionPage([], false, 0));

        GraphQLPort::send(
            GraphQLPort::query(self::QUERY, ['first' => 5, 'after' => Connection::encodeCursor(self::SECOND)]),
            [RecentActions::class => $list],
        );

        self::assertEquals(new PageOfActions(Maker::Owner, 5, self::SECOND), $list->received());
    }

    public function testNothingGivenIsTheFirstPageOfTheUsualSize(): void
    {
        $list = StandIn::giving(new ActionPage([], false, 0));

        GraphQLPort::send(GraphQLPort::query(self::QUERY), [RecentActions::class => $list]);

        self::assertEquals(new PageOfActions(Maker::Owner, null, null), $list->received());
    }

    public function testACursorThatIsNotOursNamesNoAction(): void
    {
        $list = StandIn::giving(new InvalidValue('after', 'is not the id of an action'));

        $answer = GraphQLPort::send(
            GraphQLPort::query(self::QUERY, ['after' => 'not a cursor']),
            [RecentActions::class => $list],
        );

        self::assertEquals(new PageOfActions(Maker::Owner, null, ''), $list->received());
        self::assertSame('after is not the id of an action', self::firstError($answer));
    }

    public function testThePageIsAConnectionWhoseCursorHoldsTheLastActionsId(): void
    {
        $page = new ActionPage([
            new ActionSummary(
                self::action(self::SECOND, Maker::Claude, 'undo: change note', 'the phone', self::FIRST),
                1,
                null,
            ),
            new ActionSummary(
                self::action(self::FIRST, Maker::Owner, 'change note', null, null),
                2,
                TestRows::id(self::SECOND),
            ),
        ], true, 7);

        $answer = GraphQLPort::send(GraphQLPort::query(self::QUERY), [RecentActions::class => StandIn::giving($page)]);

        self::assertSame(['data' => ['brainActions' => [
            'nodes' => [
                [
                    'id' => self::SECOND,
                    'madeBy' => 'CLAUDE',
                    'reason' => 'undo: change note',
                    'context' => 'the phone',
                    'at' => '2026-12-20T14:00:00.000Z',
                    'undoes' => self::FIRST,
                    'undoneBy' => null,
                    'changedRows' => 1,
                ],
                [
                    'id' => self::FIRST,
                    'madeBy' => 'OWNER',
                    'reason' => 'change note',
                    'context' => null,
                    'at' => '2026-12-20T14:00:00.000Z',
                    'undoes' => null,
                    'undoneBy' => self::SECOND,
                    'changedRows' => 2,
                ],
            ],
            'pageInfo' => ['hasNextPage' => true, 'endCursor' => Connection::encodeCursor(self::FIRST)],
            'totalCount' => 7,
        ]]], Responses::json($answer));
    }

    public function testAnEmptyPageHasNoCursor(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::QUERY),
            [RecentActions::class => StandIn::giving(new ActionPage([], false, 0))],
        );

        self::assertSame(['data' => ['brainActions' => [
            'nodes' => [],
            'pageInfo' => ['hasNextPage' => false, 'endCursor' => null],
            'totalCount' => 0,
        ]]], Responses::json($answer));
    }

    public function testAFirstThatIsNotPositiveIsAGraphQlError(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::QUERY, ['first' => 0]),
            [RecentActions::class => StandIn::giving(new InvalidValue('first', 'must be at least 1'))],
        );

        self::assertSame('first must be at least 1', self::firstError($answer));
    }

    public function testAStoreThatIsDownIsAGraphQlError(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::QUERY),
            [RecentActions::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'ListPage'))],
        );

        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
        self::assertNull($json['data'] ?? null);
    }

    private static function firstError(ResponseInterface $answer): mixed
    {
        $json = Responses::json($answer);
        $errors = is_array($json) ? $json['errors'] ?? null : null;
        $first = is_array($errors) ? $errors[0] ?? null : null;

        return is_array($first) ? $first['message'] ?? null : null;
    }

    private static function action(string $id, Maker $by, string $reason, ?string $context, ?string $undoes): Action
    {
        return new Action(
            TestRows::id($id),
            $by,
            $reason,
            $context,
            new DateTimeImmutable('2026-12-20T14:00:00Z'),
            $undoes === null ? null : TestRows::id($undoes),
        );
    }
}
