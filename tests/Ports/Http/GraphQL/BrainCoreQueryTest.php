<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\ReadCore\Data\CoreToRead;
use App\Application\ReadCore\ReadCore;
use App\Application\Shared\Data\Core;
use App\Application\Shared\Data\CoreMemory;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Mind;
use App\Domain\Memory\Note;
use App\Domain\Voting\CoreText;
use App\Domain\Voting\Vote;
use App\Domain\Voting\VotedMemory;
use App\Tests\Support\TestRows;
use LogicException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** Port test of `Query.brainCore`: the core as it is given, its scores to two decimals. */
final class BrainCoreQueryTest extends TestCase
{
    private const string ID = 'owner/00000000-0000-7000-8000-000000000001';
    private const string NEXT = 'owner/00000000-0000-7000-8000-000000000002';
    private const string MEMORY = '{ memoryId kind title appliesWhen text isCut score'
        . ' votes { kind points countsNow by reason at } }';
    private const string QUERY = '{ brainCore { length longest memories ' . self::MEMORY . ' next ' . self::MEMORY
        . ' } }';

    public function testTheCoreAndTheNextOnesAreShown(): void
    {
        $at = new DateTimeImmutable('2026-12-20T10:00:00Z');
        $stand = StandIn::giving(new Core(
            [self::memory(self::ID, 'at tea time', 'Warm the pot.', [
                Vote::opened(GraphQLPort::ref(self::ID), Maker::Claude, $at),
                self::vote(self::ID, Maker::Owner, new DateTimeImmutable('2026-11-20T10:00:00Z')),
            ], $at)],
            [self::memory(self::NEXT, null, str_repeat('x', 501), [
                self::vote(self::NEXT, Maker::Claude, new DateTimeImmutable('2026-10-01T10:00:00Z')),
            ], $at)],
            26,
            $at,
        ));

        $answer = GraphQLPort::send(GraphQLPort::query(self::QUERY), [ReadCore::class => $stand]);

        self::assertEquals(new CoreToRead(Maker::Owner), $stand->received());
        self::assertSame(['data' => ['brainCore' => [
            'length' => 26,
            'longest' => 10_000,
            'memories' => [[
                'memoryId' => self::ID,
                'kind' => 'NOTE',
                'title' => 'Tea',
                'appliesWhen' => 'at tea time',
                'text' => 'Warm the pot.',
                'isCut' => false,
                'score' => 2.32,
                'votes' => [
                    [
                        'kind' => 'OPENED', 'points' => 0.2, 'countsNow' => 0.2, 'by' => 'CLAUDE', 'reason' => null,
                        'at' => '2026-12-20T10:00:00.000Z',
                    ],
                    [
                        'kind' => 'VOTE', 'points' => 3, 'countsNow' => 2.12, 'by' => 'OWNER', 'reason' => 'it helped',
                        'at' => '2026-11-20T10:00:00.000Z',
                    ],
                ],
            ]],
            'next' => [[
                'memoryId' => self::NEXT,
                'kind' => 'NOTE',
                'title' => 'Tea',
                'appliesWhen' => null,
                'text' => str_repeat('x', 499) . '…',
                'isCut' => true,
                'score' => 0.4,
                'votes' => [[
                    'kind' => 'VOTE', 'points' => 1, 'countsNow' => 0.4, 'by' => 'CLAUDE', 'reason' => 'it helped',
                    'at' => '2026-10-01T10:00:00.000Z',
                ]],
            ]],
        ]]], Responses::json($answer));
    }

    public function testTheCoreOfAnAgentCanBeAskedFor(): void
    {
        $stand = StandIn::giving(new Core([], [], 0, new DateTimeImmutable('2026-12-20T10:00:00Z')));

        GraphQLPort::send(GraphQLPort::query('{ brainCore(mind: CHATGPT) { length } }'), [ReadCore::class => $stand]);

        self::assertEquals(new CoreToRead(Maker::Owner, Mind::ChatGpt), $stand->received());
    }

    public function testTheCoreOfAnotherAgentIsRefused(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query('{ brainCore(mind: CHATGPT) { length } }', [], ['x-hub-client' => 'claude']),
            [ReadCore::class => StandIn::giving(new InvalidValue('mind', "is another agent's own"))],
        );

        self::assertStringContainsString("is another agent's own", (string) $answer->getBody());
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        $answer = GraphQLPort::send(GraphQLPort::query(self::QUERY), [
            ReadCore::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'ReadCore')),
        ]);

        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    /** @param list<Vote> $votes */
    private static function memory(
        string $ref,
        ?string $when,
        string $text,
        array $votes,
        DateTimeImmutable $at,
    ): CoreMemory {
        $memory = GraphQLPort::memory($ref, ['title' => 'Tea', 'applies_when' => $when]);
        $note = Note::fromRow(TestRows::note($memory->ref->id, $memory->ref, ['text' => $text]));

        return $note instanceof Note
            ? new CoreMemory(VotedMemory::ranked($votes, $at)[0], Kind::Note, CoreText::of($memory, [$note]))
            : throw new LogicException('no note');
    }

    private static function vote(string $ref, Maker $by, DateTimeImmutable $at): Vote
    {
        $vote = Vote::cast(GraphQLPort::ref($ref), $by, true, 'it helped', $at);

        return $vote instanceof Vote ? $vote : throw new LogicException('no vote');
    }
}
