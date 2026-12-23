<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\ListMemories\Data\MemoriesToList;
use App\Application\ListMemories\ListMemories;
use App\Application\ListMemories\ReadModel\ListedMemory;
use App\Application\ListMemories\ReadModel\MemoryPage;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Memory;
use App\Tests\Support\TestRows;
use PersonalHub\Sdk\GraphQL\Connection;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** Port tests of `brainMemories`: the page asked for as the command, the page given as a connection, each refusal. */
final class BrainMemoriesQueryTest extends TestCase
{
    private const string FIRST = '00000000-0000-7000-8000-000000000001';
    private const string SECOND = '00000000-0000-7000-8000-000000000002';
    private const string QUERY = 'query($mind: BrainMind, $kind: BrainKind, $from: DateTime, $to: DateTime,'
        . ' $order: BrainMemoryOrder, $first: Int, $after: String)'
        . ' { brainMemories(mind: $mind, kind: $kind, happenedFrom: $from, happenedTo: $to,'
        . ' order: $order, first: $first, after: $after)'
        . ' { nodes { id kind title happenedFrom happenedTo properties score linkCount }'
        . ' pageInfo { hasNextPage endCursor } totalCount } }';

    public function testTheArgumentsAreThePageAsked(): void
    {
        $list = StandIn::giving(new MemoryPage([], false, 0));

        GraphQLPort::send(GraphQLPort::query(self::QUERY, [
            'mind' => 'CLAUDE',
            'kind' => 'COUPON',
            'from' => '2026-01-01T00:00:00Z',
            'to' => '2026-01-31T00:00:00Z',
            'order' => 'SCORE',
            'first' => 5,
            'after' => Connection::encodeCursor(self::SECOND),
        ], ['x-hub-client' => 'claude']), [ListMemories::class => $list]);

        self::assertEquals(
            new MemoriesToList(
                Maker::Claude,
                'claude',
                'coupon',
                '2026-01-01T00:00:00Z',
                '2026-01-31T00:00:00Z',
                'score',
                5,
                self::SECOND,
            ),
            $list->received(),
        );
    }

    public function testNothingAskedIsTheFirstPageOfTheOwnersMemoriesOfEveryKindTheLatestFirst(): void
    {
        $list = StandIn::giving(new MemoryPage([], false, 0));

        $answer = GraphQLPort::send(
            GraphQLPort::query(self::QUERY),
            [ListMemories::class => $list],
        );

        self::assertEquals(self::first(null, null), $list->received());
        self::assertSame(['data' => ['brainMemories' => [
            'nodes' => [],
            'pageInfo' => ['hasNextPage' => false, 'endCursor' => null],
            'totalCount' => 0,
        ]]], Responses::json($answer));
    }

    public function testACursorThatIsNotOursNamesNoMemory(): void
    {
        $list = StandIn::giving(new InvalidValue('after', 'is not the id of a memory'));

        $answer = GraphQLPort::send(
            GraphQLPort::query(self::QUERY, ['kind' => 'COUPON', 'after' => 'not a cursor']),
            [ListMemories::class => $list],
        );

        self::assertEquals(self::first('coupon', ''), $list->received());
        self::assertSame('after is not the id of a memory', self::firstError($answer));
    }

    public function testThePageIsAConnectionWhoseCursorHoldsTheLastMemorysId(): void
    {
        $page = new MemoryPage([
            new ListedMemory(
                self::coupon(self::SECOND, 'Coffee', '2026-01-01T00:00:00.000000+00:00', ['minimum_spend' => 5000]),
                2.3456,
                3,
            ),
            new ListedMemory(self::coupon(self::FIRST, 'No date on it', null, []), 0.0, 0),
        ], true, 7);

        $answer = GraphQLPort::send(
            GraphQLPort::query(self::QUERY, ['kind' => 'COUPON']),
            [ListMemories::class => StandIn::giving($page)],
        );

        self::assertStringContainsString('"properties":{}', (string) $answer->getBody());
        self::assertSame(['data' => ['brainMemories' => [
            'nodes' => [
                [
                    'id' => 'owner/' . self::SECOND,
                    'kind' => 'COUPON',
                    'title' => 'Coffee',
                    'happenedFrom' => '2026-01-01T00:00:00.000Z',
                    'happenedTo' => '2026-01-01T00:00:00.000Z',
                    'properties' => ['minimum_spend' => 5000],
                    'score' => 2.35,
                    'linkCount' => 3,
                ],
                [
                    'id' => 'owner/' . self::FIRST,
                    'kind' => 'COUPON',
                    'title' => 'No date on it',
                    'happenedFrom' => null,
                    'happenedTo' => null,
                    'properties' => [],
                    'score' => 0,
                    'linkCount' => 0,
                ],
            ],
            'pageInfo' => ['hasNextPage' => true, 'endCursor' => Connection::encodeCursor(self::FIRST)],
            'totalCount' => 7,
        ]]], Responses::json($answer));
    }

    public function testAStoreThatIsDownIsAGraphQlError(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::QUERY, ['kind' => 'COUPON']),
            [ListMemories::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'ListPage'))],
        );

        self::assertNotNull(self::firstError($answer));
        $json = Responses::json($answer);
        self::assertNull(is_array($json) ? $json['data'] ?? null : null);
    }

    private static function first(?string $kind, ?string $after): MemoriesToList
    {
        return new MemoriesToList(Maker::Owner, 'owner', $kind, null, null, 'latest', null, $after);
    }

    private static function firstError(ResponseInterface $answer): mixed
    {
        $json = Responses::json($answer);
        $errors = is_array($json) ? $json['errors'] ?? null : null;
        $first = is_array($errors) ? $errors[0] ?? null : null;

        return is_array($first) ? $first['message'] ?? null : null;
    }

    /** @param array<string, mixed> $properties */
    private static function coupon(string $id, string $title, ?string $at, array $properties): Memory
    {
        $memory = Memory::fromRow(TestRows::memory(TestRows::id($id), with: [
            'kind' => 'coupon',
            'title' => $title,
            'happened_from' => $at,
            'happened_to' => $at,
            'properties' => $properties,
        ]));

        return $memory instanceof Memory ? $memory : throw new RuntimeException($memory->problem);
    }
}
