<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\ProposeMemory\Data\MemoryProposal;
use App\Application\ProposeMemory\Error\ProposalIdTaken;
use App\Application\ProposeMemory\ProposeMemory;
use App\Domain\Intake\Candidate;
use App\Domain\Intake\CandidateMessage;
use App\Domain\Intake\Change;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Mind;
use App\Tests\Support\TestRows;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** Port test of `Mutation.proposeBrainMemory`: the input made into ProposeMemory's command, the answers. */
final class ProposeBrainMemoryMutationTest extends TestCase
{
    private const string MUTATION = 'mutation($input: ProposeBrainMemoryInput!) { proposeBrainMemory(input: $input) '
        . '{ proposal { proposalId address service recordId change kind title sender status outcome reasons'
        . ' memoryId choices { index } arrivedAt decidedAt error } userErrors { path code message } } }';

    public function testTheInputIsTheCommand(): void
    {
        $stand = StandIn::giving(self::receipt());

        GraphQLPort::send(GraphQLPort::query(self::MUTATION, ['input' => [
            'proposalId' => 'p-1',
            'source' => ['service' => 'activities', 'recordId' => 'ride-1'],
            'change' => 'OBSERVED',
            'kind' => 'ACTIVITY',
            'title' => 'Morning ride',
            'happenedFrom' => '2026-12-20T08:00:00Z',
            'happenedTo' => '2026-12-20T09:00:00Z',
            'happenedShape' => ['type' => 'Point', 'coordinates' => [19.04, 47.5]],
            'properties' => ['sport' => 'cycling'],
            'smallCopy' => ['name' => 'Morning ride'],
            'aliases' => ['the usual loop'],
            'evidence' => 'felt good',
        ]]), [ProposeMemory::class => $stand]);

        self::assertEquals(new MemoryProposal(
            'p-1',
            'activities',
            'ride-1',
            'observed',
            'activity',
            'Morning ride',
            '2026-12-20T08:00:00Z',
            '2026-12-20T09:00:00Z',
            '{"type":"Point","coordinates":[19.04,47.5]}',
            ['sport' => 'cycling'],
            ['name' => 'Morning ride'],
            ['the usual loop'],
            'felt good',
        ), $stand->received());
    }

    public function testWhatIsLeftOutIsNotGiven(): void
    {
        $stand = StandIn::giving(self::receipt());

        GraphQLPort::send(GraphQLPort::query(self::MUTATION, ['input' => [
            'proposalId' => 'p-2',
            'source' => ['service' => 'mail', 'recordId' => 'm-1'],
            'change' => 'DELETED',
            'kind' => 'MAIL',
        ]]), [ProposeMemory::class => $stand]);

        self::assertEquals(new MemoryProposal('p-2', 'mail', 'm-1', 'deleted', 'mail'), $stand->received());
    }

    public function testTheReceiptIsTheProposalWaiting(): void
    {
        $answer = GraphQLPort::send(GraphQLPort::query(self::MUTATION, ['input' => [
            'proposalId' => 'p-1',
            'source' => ['service' => 'activities', 'recordId' => 'ride-1'],
            'change' => 'OBSERVED',
            'kind' => 'ACTIVITY',
        ]]), [ProposeMemory::class => StandIn::giving(self::receipt())]);

        self::assertSame(['data' => ['proposeBrainMemory' => [
            'proposal' => [
                'proposalId' => 'p-1',
                'address' => 'hub://activities/ride-1',
                'service' => 'activities',
                'recordId' => 'ride-1',
                'change' => 'OBSERVED',
                'kind' => 'ACTIVITY',
                'title' => 'Morning ride',
                'sender' => null,
                'status' => 'WAITING',
                'outcome' => null,
                'reasons' => [],
                'memoryId' => null,
                'choices' => [],
                'arrivedAt' => '2026-12-20T08:00:00.000Z',
                'decidedAt' => null,
                'error' => null,
            ],
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    /** @return iterable<string, array{object, array<string, mixed>}> */
    public static function refusals(): iterable
    {
        yield 'a value that cannot be' => [
            new InvalidValue('record_id', 'is empty or longer than 200 characters'),
            [
                'path' => ['input', 'recordId'],
                'code' => 'INVALID_VALUE',
                'message' => 'recordId is empty or longer than 200 characters',
            ],
        ];
        yield 'a proposal id used with other contents' => [
            new ProposalIdTaken('p-1'),
            [
                'path' => ['input', 'proposalId'],
                'code' => 'PROPOSAL_ID_TAKEN',
                'message' => 'The proposal id "p-1" was already used with other contents.',
            ],
        ];
    }

    /** @param array<string, mixed> $userError */
    #[DataProvider('refusals')]
    public function testARefusalIsAUserError(object $refusal, array $userError): void
    {
        $answer = GraphQLPort::send(GraphQLPort::query(self::MUTATION, ['input' => [
            'proposalId' => 'p-1',
            'source' => ['service' => 'activities', 'recordId' => 'ride-1'],
            'change' => 'OBSERVED',
            'kind' => 'ACTIVITY',
        ]]), [ProposeMemory::class => StandIn::giving($refusal)]);

        self::assertSame(['data' => ['proposeBrainMemory' => [
            'proposal' => null,
            'userErrors' => [$userError],
        ]]], Responses::json($answer));
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        $answer = GraphQLPort::send(GraphQLPort::query(self::MUTATION, ['input' => [
            'proposalId' => 'p-1',
            'source' => ['service' => 'activities', 'recordId' => 'ride-1'],
            'change' => 'OBSERVED',
            'kind' => 'ACTIVITY',
        ]]), [ProposeMemory::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'ProposeMemory'))]);

        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    private static function receipt(): Candidate
    {
        return Candidate::arrived(
            TestRows::id('00000000-0000-7000-8000-000000000001'),
            Mind::Owner,
            'p-1',
            'activities',
            'ride-1',
            new CandidateMessage(
                Change::Observed,
                Kind::Activity,
                'Morning ride',
                null,
                null,
                null,
                ['sport' => 'cycling'],
                'hub://activities/ride-1',
                [],
                [],
                null,
            ),
            'hash',
            new DateTimeImmutable('2026-12-20T08:00:00Z'),
        );
    }
}
