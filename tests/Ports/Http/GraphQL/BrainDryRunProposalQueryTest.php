<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\DryRunProposal\DryRunProposal;
use App\Application\ProposeMemory\Data\MemoryProposal;
use App\Domain\Intake\Decision;
use App\Domain\Memory\InvalidValue;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** Port test of `Query.brainDryRunProposal`: the input made into DryRunProposal's command (as proposeBrainMemory's), the decision as it would be. */
final class BrainDryRunProposalQueryTest extends TestCase
{
    private const string QUERY = 'query($input: ProposeBrainMemoryInput!) { brainDryRunProposal(input: $input)'
        . ' { dryRun { outcome reasons memoryId choices { index outcome memoryId reasons } }'
        . ' userErrors { path code message } } }';
    private const array INPUT = [
        'proposalId' => 'p-1',
        'source' => ['service' => 'mail', 'recordId' => 'm-1'],
        'change' => 'OBSERVED',
        'kind' => 'MAIL',
        'title' => 'Receipt',
        'properties' => ['from' => ['address' => 'shop@example.com']],
        'smallCopy' => ['subject' => 'Receipt'],
        'aliases' => ['the receipt'],
    ];

    public function testTheInputIsTheCommand(): void
    {
        $stand = StandIn::giving(Decision::keep(['a reason']));

        GraphQLPort::send(GraphQLPort::query(self::QUERY, ['input' => self::INPUT]), [DryRunProposal::class => $stand]);

        self::assertEquals(new MemoryProposal(
            'p-1',
            'mail',
            'm-1',
            'observed',
            'mail',
            'Receipt',
            properties: ['from' => ['address' => 'shop@example.com']],
            smallCopy: ['subject' => 'Receipt'],
            aliases: ['the receipt'],
        ), $stand->received());
    }

    public function testADecisionIsTheDryRun(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::QUERY, ['input' => self::INPUT]),
            [DryRunProposal::class => StandIn::giving(Decision::update(GraphQLPort::ref('owner/'
                . '00000000-0000-7000-8000-000000000005'), ['a memory already holds hub://mail/m-1']))],
        );

        self::assertSame(['data' => ['brainDryRunProposal' => [
            'dryRun' => [
                'outcome' => 'UPDATE',
                'reasons' => ['a memory already holds hub://mail/m-1'],
                'memoryId' => 'owner/00000000-0000-7000-8000-000000000005',
                'choices' => [],
            ],
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    public function testAHoldHasItsChoices(): void
    {
        $hold = Decision::hold(
            'no rule',
            [Decision::keep(['kept by choice']), Decision::forget(['forgotten by choice'])],
        );

        $answer = GraphQLPort::send(
            GraphQLPort::query(self::QUERY, ['input' => self::INPUT]),
            [DryRunProposal::class => StandIn::giving($hold)],
        );

        self::assertSame(['data' => ['brainDryRunProposal' => [
            'dryRun' => [
                'outcome' => 'HOLD',
                'reasons' => ['no rule'],
                'memoryId' => null,
                'choices' => [
                    ['index' => 0, 'outcome' => 'KEEP', 'memoryId' => null, 'reasons' => ['kept by choice']],
                    ['index' => 1, 'outcome' => 'FORGET', 'memoryId' => null, 'reasons' => ['forgotten by choice']],
                ],
            ],
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    public function testAnInputRefusedIsAUserError(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::QUERY, ['input' => self::INPUT]),
            [DryRunProposal::class => StandIn::giving(new InvalidValue('record_id', 'is empty'))],
        );

        self::assertSame(['data' => ['brainDryRunProposal' => [
            'dryRun' => null,
            'userErrors' => [[
                'path' => ['input', 'recordId'],
                'code' => 'INVALID_VALUE',
                'message' => 'recordId is empty',
            ]],
        ]]], Responses::json($answer));
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::QUERY, ['input' => self::INPUT]),
            [DryRunProposal::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'DryRun'))],
        );

        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }
}
