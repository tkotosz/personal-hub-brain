<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\GetProposal\Data\WhichProposal;
use App\Application\GetProposal\GetProposal;
use App\Application\Shared\Error\NotFound;
use App\Domain\Intake\Candidate;
use App\Domain\Intake\CandidateMessage;
use App\Domain\Intake\Change;
use App\Domain\Intake\Decision;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Mind;
use App\Tests\Support\TestRows;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** Port test of `Query.brainProposal`: the proposal id made into GetProposal's command, the receipt as it stands. */
final class BrainProposalQueryTest extends TestCase
{
    private const string QUERY = 'query { brainProposal(proposalId: "p-1") { proposalId address change kind'
        . ' title sender status outcome reasons memoryId choices { index outcome memoryId reasons } arrivedAt'
        . ' decidedAt error } }';
    private const string MEMORY = '00000000-0000-7000-8000-000000000005';

    public function testTheProposalIdIsTheCommand(): void
    {
        $stand = StandIn::giving(self::candidate());

        GraphQLPort::send(GraphQLPort::query(self::QUERY), [GetProposal::class => $stand]);

        self::assertEquals(new WhichProposal('p-1'), $stand->received());
    }

    public function testAKeptProposalIsDecidedAndNamesItsMemory(): void
    {
        $decided = self::candidate()->decided(
            Decision::keep(['a new activity']),
            new DateTimeImmutable('2026-12-20T08:05:00Z'),
            TestRows::id('00000000-0000-7000-8000-000000000009'),
            TestRows::id(self::MEMORY),
        );

        $answer = GraphQLPort::send(GraphQLPort::query(self::QUERY), [GetProposal::class => StandIn::giving($decided)]);

        self::assertSame(['data' => ['brainProposal' => [
            'proposalId' => 'p-1',
            'address' => 'hub://mail/m-1',
            'change' => 'OBSERVED',
            'kind' => 'MAIL',
            'title' => 'Receipt',
            'sender' => 'shop@example.com',
            'status' => 'DECIDED',
            'outcome' => 'KEEP',
            'reasons' => ['a new activity'],
            'memoryId' => 'owner/' . self::MEMORY,
            'choices' => [],
            'arrivedAt' => '2026-12-20T08:00:00.000Z',
            'decidedAt' => '2026-12-20T08:05:00.000Z',
            'error' => null,
        ]]], Responses::json($answer));
    }

    public function testAHeldProposalHasItsChoices(): void
    {
        $held = self::candidate()->held(
            Decision::hold('no rule covers it', [Decision::keep(['keep it']), Decision::forget(['forget it'])]),
            new DateTimeImmutable('2026-12-20T08:05:00Z'),
        );

        $answer = GraphQLPort::send(GraphQLPort::query(self::QUERY), [GetProposal::class => StandIn::giving($held)]);

        $json = Responses::json($answer);
        self::assertIsArray($json);
        $data = $json['data'] ?? null;
        self::assertIsArray($data);
        $proposal = $data['brainProposal'] ?? null;
        self::assertIsArray($proposal);
        self::assertSame('HELD', $proposal['status']);
        self::assertSame('HOLD', $proposal['outcome']);
        self::assertSame(['no rule covers it'], $proposal['reasons']);
        self::assertSame([
            ['index' => 0, 'outcome' => 'KEEP', 'memoryId' => null, 'reasons' => ['keep it']],
            ['index' => 1, 'outcome' => 'FORGET', 'memoryId' => null, 'reasons' => ['forget it']],
        ], $proposal['choices']);
    }

    public function testAProposalIdNothingWasProposedUnderIsNull(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::QUERY),
            [GetProposal::class => StandIn::giving(new NotFound('proposal', 'p-1'))],
        );

        self::assertSame(['data' => ['brainProposal' => null]], Responses::json($answer));
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::QUERY),
            [GetProposal::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'GetProposal'))],
        );

        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    private static function candidate(): Candidate
    {
        return Candidate::arrived(
            TestRows::id('00000000-0000-7000-8000-000000000001'),
            Mind::Owner,
            'p-1',
            'mail',
            'm-1',
            new CandidateMessage(
                Change::Observed,
                Kind::Mail,
                'Receipt',
                null,
                null,
                null,
                ['from' => ['address' => 'shop@example.com']],
                'hub://mail/m-1',
                [],
                [],
                null,
            ),
            'hash',
            new DateTimeImmutable('2026-12-20T08:00:00Z'),
        );
    }
}
