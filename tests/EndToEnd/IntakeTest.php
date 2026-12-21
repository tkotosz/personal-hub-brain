<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Infrastructure\Memory\InMemoryCandidates;
use App\Presentation\Events\HandleEvent;
use App\Tests\TestContainer;
use CloudEvents\V1\CloudEvent;
use PDO;
use PHPUnit\Framework\TestCase;
use Tkotosz\CloudEventsOutbox\Pdo\Deduplication;

/** End to end: a proposal sent through GraphQL, its event handled, and the receipt and the memory read back. */
final class IntakeTest extends TestCase
{
    public function testAProposalThroughGraphQLAndItsEventEndsKept(): void
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec(
            'CREATE TABLE processed_events (consumer TEXT, event_id TEXT, processed_at TEXT, '
            . 'PRIMARY KEY (consumer, event_id))',
        );
        $kernel = TestContainer::kernel([Deduplication::class => new Deduplication($pdo)]);
        $container = $kernel->container();

        $proposed = GraphQLCalls::graphql(
            $kernel,
            'mutation { proposeBrainMemory(input: {proposalId: "p-1", source: {service: "activities", recordId:'
            . ' "ride-1"}, change: OBSERVED, kind: ACTIVITY, title: "Morning ride", properties: {sport: "cycling"}})'
            . ' { proposal { status } userErrors { code } } }',
        );
        self::assertSame('WAITING', GraphQLCalls::dataAt($proposed, 'proposeBrainMemory', 'proposal', 'status'));

        $announced = $container->get(InMemoryCandidates::class)->announced();
        self::assertCount(1, $announced);
        $event = new CloudEvent('e1', 'brain', $announced[0]->type, $announced[0]->data);
        $container->get(HandleEvent::class)($event);
        $container->get(HandleEvent::class)($event);

        $receipt = GraphQLCalls::graphql(
            $kernel,
            'query { brainProposal(proposalId: "p-1") { status outcome reasons memoryId } }',
        );
        self::assertSame('DECIDED', GraphQLCalls::dataAt($receipt, 'brainProposal', 'status'));
        self::assertSame('KEEP', GraphQLCalls::dataAt($receipt, 'brainProposal', 'outcome'));
        self::assertSame(['every activity is kept'], GraphQLCalls::dataAt($receipt, 'brainProposal', 'reasons'));
        $memory = GraphQLCalls::graphql(
            $kernel,
            'query($id: ID!) { brainMemory(id: $id) { kind title madeBy references { address } } }',
            ['id' => GraphQLCalls::dataAt($receipt, 'brainProposal', 'memoryId')],
        );
        self::assertSame(
            ['kind' => 'ACTIVITY', 'title' => 'Morning ride', 'madeBy' => 'SYSTEM', 'references' => [
                ['address' => 'hub://activities/ride-1'],
            ]],
            GraphQLCalls::dataAt($memory, 'brainMemory'),
        );
    }
}
