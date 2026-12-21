<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\ReviewPile\Data\HeldPage;
use App\Application\ReviewPile\Data\PageOfHeld;
use App\Application\ReviewPile\ReviewPile;
use App\Domain\Intake\Candidate;
use App\Domain\Intake\CandidateMessage;
use App\Domain\Intake\Change;
use App\Domain\Intake\Decision;
use App\Domain\Intake\HeldPosition;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Mind;
use App\Tests\Support\TestRows;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** Port test of `Query.brainReviewPile`: the arguments made into ReviewPile's command, the page as a connection. */
final class BrainReviewPileQueryTest extends TestCase
{
    private const string QUERY = 'query($service: String, $first: Int, $after: String) {'
        . ' brainReviewPile(service: $service, first: $first, after: $after) { nodes { proposalId status outcome'
        . ' reasons choices { index outcome reasons } } pageInfo { hasNextPage endCursor } totalCount } }';
    private const string FIRST = '00000000-0000-7000-8000-000000000001';

    public function testTheArgumentsAreThePageAsked(): void
    {
        $list = StandIn::giving(new HeldPage([], false, 0));
        $position = new HeldPosition(new DateTimeImmutable('2026-12-20T08:00:00Z'), TestRows::id(self::FIRST));

        GraphQLPort::send(GraphQLPort::query(self::QUERY, [
            'service' => 'mail',
            'first' => 5,
            'after' => base64_encode($position->asString()),
        ]), [ReviewPile::class => $list]);

        self::assertEquals(new PageOfHeld('mail', 5, $position), $list->received());
    }

    public function testNothingGivenIsTheFirstPageOfTheUsualSize(): void
    {
        $list = StandIn::giving(new HeldPage([], false, 0));

        GraphQLPort::send(GraphQLPort::query(self::QUERY), [ReviewPile::class => $list]);

        self::assertEquals(new PageOfHeld(null, null, null), $list->received());
    }

    public function testACursorThatIsNotOursIsAGraphQLErrorAndNothingIsRead(): void
    {
        $list = StandIn::giving(new HeldPage([], false, 0));

        $answer = GraphQLPort::send(GraphQLPort::query(self::QUERY, ['after' => 'not a cursor']), [
            ReviewPile::class => $list,
        ]);

        self::assertSame('after is not a position in the review pile', self::firstError($answer));
    }

    public function testThePageIsAConnectionWhoseCursorIsTheLastProposalsPosition(): void
    {
        $page = new HeldPage([self::held('p-1'), self::held('p-2')], true, 7);

        $answer = GraphQLPort::send(GraphQLPort::query(self::QUERY), [ReviewPile::class => StandIn::giving($page)]);

        $choices = [
            ['index' => 0, 'outcome' => 'KEEP', 'reasons' => ['kept by choice']],
            ['index' => 1, 'outcome' => 'FORGET', 'reasons' => ['forgotten by choice']],
        ];
        self::assertSame(['data' => ['brainReviewPile' => [
            'nodes' => [
                ['proposalId' => 'p-1', 'status' => 'HELD', 'outcome' => 'HOLD', 'reasons' => ['no rule'],
                    'choices' => $choices],
                ['proposalId' => 'p-2', 'status' => 'HELD', 'outcome' => 'HOLD', 'reasons' => ['no rule'],
                    'choices' => $choices],
            ],
            'pageInfo' => [
                'hasNextPage' => true,
                'endCursor' => base64_encode(new HeldPosition(
                    new DateTimeImmutable('2026-12-20T08:00:00Z'),
                    TestRows::id(self::FIRST),
                )->asString()),
            ],
            'totalCount' => 7,
        ]]], Responses::json($answer));
    }

    public function testAnEmptyPageHasNoCursor(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::QUERY),
            [ReviewPile::class => StandIn::giving(new HeldPage([], false, 0))],
        );

        self::assertSame(['data' => ['brainReviewPile' => [
            'nodes' => [],
            'pageInfo' => ['hasNextPage' => false, 'endCursor' => null],
            'totalCount' => 0,
        ]]], Responses::json($answer));
    }

    public function testAPageRefusedIsAGraphQLError(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::QUERY, ['first' => 0]),
            [ReviewPile::class => StandIn::giving(new InvalidValue('first', 'must be at least 1'))],
        );

        self::assertSame('first must be at least 1', self::firstError($answer));
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::QUERY),
            [ReviewPile::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'ReviewPile'))],
        );

        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    private static function held(string $proposalId): Candidate
    {
        $candidate = Candidate::arrived(
            TestRows::id(self::FIRST),
            Mind::Owner,
            $proposalId,
            'mail',
            "record-{$proposalId}",
            new CandidateMessage(
                Change::Observed,
                Kind::Mail,
                'Receipt',
                null,
                null,
                null,
                ['from' => ['address' => 'shop@example.com']],
                "hub://mail/record-{$proposalId}",
                [],
                [],
                null,
            ),
            'hash',
            new DateTimeImmutable('2026-12-20T08:00:00Z'),
        );

        return $candidate->held(
            Decision::hold('no rule', [Decision::keep(['kept by choice']), Decision::forget(['forgotten by choice'])]),
            new DateTimeImmutable('2026-12-20T08:05:00Z'),
        );
    }

    private static function firstError(mixed $answer): string
    {
        $json = Responses::json($answer);
        self::assertIsArray($json);
        $errors = $json['errors'] ?? null;
        self::assertIsArray($errors);
        $first = $errors[0] ?? null;
        self::assertIsArray($first);
        $message = $first['message'] ?? null;
        self::assertIsString($message);

        return $message;
    }
}
