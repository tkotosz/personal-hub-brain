<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\AnswerProposal\AnswerProposal;
use App\Application\AnswerProposal\Data\Answered;
use App\Application\AnswerProposal\Data\ProposalAnswer;
use App\Application\AnswerProposal\Error\CantRemember;
use App\Application\AnswerProposal\Error\NoSuchChoice;
use App\Application\AnswerProposal\Error\NotHeld;
use App\Application\Shared\Data\By;
use App\Application\Shared\Error\NotFound;
use App\Domain\Intake\Candidate;
use App\Domain\Intake\CandidateMessage;
use App\Domain\Intake\CandidateState;
use App\Domain\Intake\Change;
use App\Domain\Intake\Decision;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Mind;
use App\Tests\Support\TestRows;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** Port test of `Mutation.answerBrainProposal`: the input and the caller made into AnswerProposal's command, the answers. */
final class AnswerBrainProposalMutationTest extends TestCase
{
    private const string MUTATION = 'mutation($input: AnswerBrainProposalInput!) { answerBrainProposal(input: $input)'
        . ' { proposal { proposalId status outcome reasons memoryId } rule { id } settled'
        . ' userErrors { path code message } } }';
    private const string MEMORY = '00000000-0000-7000-8000-000000000005';

    public function testTheInputAndTheCallerAreTheCommand(): void
    {
        $stand = StandIn::giving(self::decided());

        GraphQLPort::send(GraphQLPort::query(self::MUTATION, ['input' => [
            'proposalId' => 'p-1',
            'choice' => 1,
            'remember' => 'DOMAIN',
            'subject' => 'invoice',
        ]], ['x-hub-client' => 'claude']), [AnswerProposal::class => $stand]);

        self::assertEquals(
            new ProposalAnswer(new By(Maker::Claude), 'p-1', 1, 'domain', 'invoice'),
            $stand->received(),
        );
    }

    public function testWhatIsLeftOutIsNotGiven(): void
    {
        $stand = StandIn::giving(self::decided());

        GraphQLPort::send(
            GraphQLPort::query(self::MUTATION, ['input' => ['proposalId' => 'p-1', 'choice' => 0]]),
            [AnswerProposal::class => $stand],
        );

        self::assertEquals(new ProposalAnswer(new By(Maker::Owner), 'p-1', 0), $stand->received());
    }

    public function testTheAnswerIsTheProposalAsItEnded(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::MUTATION, ['input' => ['proposalId' => 'p-1', 'choice' => 0]]),
            [AnswerProposal::class => StandIn::giving(self::decided())],
        );

        self::assertSame(['data' => ['answerBrainProposal' => [
            'proposal' => [
                'proposalId' => 'p-1',
                'status' => 'DECIDED',
                'outcome' => 'KEEP',
                'reasons' => ['kept by choice', 'answered by owner'],
                'memoryId' => 'owner/' . self::MEMORY,
            ],
            'rule' => null,
            'settled' => 0,
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    /** @return iterable<string, array{object, array<string, mixed>}> */
    public static function refusals(): iterable
    {
        yield 'a value that cannot be' => [
            new InvalidValue('subject', 'is empty or longer than 200 characters'),
            ['path' => ['input', 'subject'], 'code' => 'INVALID_VALUE',
                'message' => 'subject is empty or longer than 200 characters'],
        ];
        yield 'no such proposal' => [
            new NotFound('proposal', 'p-1'),
            ['path' => null, 'code' => 'NOT_FOUND', 'message' => 'There is no proposal p-1.'],
        ];
        yield 'not held' => [
            new NotHeld('p-1', CandidateState::Decided),
            ['path' => ['input', 'proposalId'], 'code' => 'NOT_HELD',
                'message' => 'The proposal "p-1" is not waiting for an answer: it is decided.'],
        ];
        yield 'no such choice' => [
            new NoSuchChoice(5, 2),
            ['path' => ['input', 'choice'], 'code' => 'NO_SUCH_CHOICE',
                'message' => 'The proposal has no choice 5: it has 2, indexes 0 to 1.'],
        ];
        yield 'cannot remember' => [
            new CantRemember('only a mail\'s sender is remembered'),
            ['path' => ['input', 'remember'], 'code' => 'CANT_REMEMBER',
                'message' => 'The answer can\'t be remembered: only a mail\'s sender is remembered.'],
        ];
    }

    /** @param array<string, mixed> $userError */
    #[DataProvider('refusals')]
    public function testARefusalIsAUserError(object $refusal, array $userError): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::MUTATION, ['input' => ['proposalId' => 'p-1', 'choice' => 0]]),
            [AnswerProposal::class => StandIn::giving($refusal)],
        );

        self::assertSame(['data' => ['answerBrainProposal' => [
            'proposal' => null,
            'rule' => null,
            'settled' => 0,
            'userErrors' => [$userError],
        ]]], Responses::json($answer));
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::MUTATION, ['input' => ['proposalId' => 'p-1', 'choice' => 0]]),
            [AnswerProposal::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'Answer'))],
        );

        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    private static function decided(): Answered
    {
        $candidate = Candidate::arrived(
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

        return new Answered($candidate->decided(
            Decision::keep(['kept by choice', 'answered by owner']),
            new DateTimeImmutable('2026-12-20T08:05:00Z'),
            TestRows::id('00000000-0000-7000-8000-000000000009'),
            TestRows::id(self::MEMORY),
        ), null, 0);
    }
}
