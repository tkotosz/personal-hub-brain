<?php

declare(strict_types=1);

namespace App\Tests\Ports\Events;

use App\Application\Intake\IntakeRun;
use App\Application\ProcessProposal\Data\ProposalToProcess;
use App\Application\ProcessProposal\ProcessProposal;
use App\Application\ResendSearchDocuments\Data\ReindexRequested;
use App\Application\ResendSearchDocuments\Data\Resent;
use App\Application\ResendSearchDocuments\ResendSearchDocuments;
use App\Presentation\Events\HandleEvent;
use App\Tests\TestContainer;
use CloudEvents\V1\CloudEvent;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tkotosz\CloudEventsOutbox\Pdo\Deduplication;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;
use Turnout\Pipelines;
use Turnout\Testing\StandIn;

/**
 * A port test of the way in for events: the search service's reindex request made into the use
 * case's command, handled once (a repeat skipped), a malformed one left alone, and a use case that
 * broke thrown, so the message stays on the queue. Which services a request names is the use
 * case's own rule (its feature).
 */
final class HandleEventTest extends TestCase
{
    public function testTheRequestIsTheCommandAndARepeatIsSkipped(): void
    {
        $received = [];
        $resend = Pipeline::for(ReindexRequested::class)->pipe(
            static function (ReindexRequested $request) use (&$received): Resent {
                $received[] = $request;

                return new Resent(0);
            },
        );
        $handle = self::handler($resend);
        $forBrain = self::request('e1', ['reindexId' => 'r1', 'services' => ['brain', 'media']]);
        $everyone = self::request('e2', ['reindexId' => 'r2', 'services' => null]);
        $others = self::request('e3', ['reindexId' => 'r3', 'services' => ['media']]);

        $handle($forBrain);
        $handle($forBrain);
        $handle($everyone);
        $handle($others);

        self::assertEquals([
            new ReindexRequested('r1', ['brain', 'media']),
            new ReindexRequested('r2', null),
            new ReindexRequested('r3', ['media']),
        ], $received);
    }

    public function testAMalformedRequestIsLeftAlone(): void
    {
        $received = [];
        $resend = Pipeline::for(ReindexRequested::class)->pipe(
            static function (ReindexRequested $request) use (&$received): Resent {
                $received[] = $request;

                return new Resent(0);
            },
        );
        $handle = self::handler($resend);

        $handle(self::request('e1', ['services' => ['brain']]));
        $handle(self::request('e2', ['reindexId' => 7, 'services' => null]));
        $handle(new CloudEvent('e3', 'search', 'search.reindex.requested', 'not an object'));

        self::assertSame([], $received);
    }

    public function testAnEventOfAnotherTypeIsLeftAlone(): void
    {
        $received = [];
        $handle = self::handler(Pipeline::for(ReindexRequested::class)->pipe(
            static function (ReindexRequested $request) use (&$received): Resent {
                $received[] = $request;

                return new Resent(0);
            },
        ));

        $handle(new CloudEvent('e1', 'media', 'media.entry.created', ['id' => 'x']));

        self::assertSame([], $received);
    }

    public function testAUseCaseThatBrokeThrows(): void
    {
        $broke = new BrokenPipe(new RuntimeException('database down'), 'SendAll');
        $handle = self::handler(StandIn::giving($broke));

        try {
            $handle(self::request('e1', ['reindexId' => 'r1', 'services' => null]));
            self::fail('The failure was swallowed');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('database down', $e->getMessage());
        }
    }

    public function testAReceivedProposalIsTheCommandAndARepeatIsSkipped(): void
    {
        $received = [];
        $handle = self::proposalHandler(self::recording($received));
        $event = new CloudEvent('e1', 'brain', 'brain.proposal.received', [
            'proposalId' => 'p-1',
            'candidateId' => 'c-1',
        ]);

        $handle($event);
        $handle($event);

        self::assertEquals([new ProposalToProcess('p-1')], $received);
    }

    public function testAReceivedProposalWithoutAnIdIsLeftAlone(): void
    {
        $received = [];
        $handle = self::proposalHandler(self::recording($received));

        $handle(new CloudEvent('e1', 'brain', 'brain.proposal.received', ['proposalId' => 7]));
        $handle(new CloudEvent('e2', 'brain', 'brain.proposal.received', 'not an object'));

        self::assertSame([], $received);
    }

    /**
     * @param list<ProposalToProcess> $received
     * @return Pipeline<ProposalToProcess, IntakeRun, BrokenPipe>
     */
    private static function recording(array &$received): Pipeline
    {
        return Pipeline::for(ProposalToProcess::class)->pipe(
            static function (ProposalToProcess $proposal) use (&$received): IntakeRun {
                $received[] = $proposal;

                return new IntakeRun();
            },
        );
    }

    public function testAnIntakeThatBrokeThrows(): void
    {
        $broke = new BrokenPipe(new RuntimeException('database down'), 'Process');
        $handle = self::proposalHandler(StandIn::giving($broke));

        try {
            $handle(new CloudEvent('e1', 'brain', 'brain.proposal.received', ['proposalId' => 'p-1']));
            self::fail('The failure was swallowed');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('database down', $e->getMessage());
        }
    }

    /** @param StandIn|Pipeline<ProposalToProcess, IntakeRun, BrokenPipe> $process */
    private static function proposalHandler(StandIn|Pipeline $process): HandleEvent
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec(
            'CREATE TABLE processed_events (consumer TEXT, event_id TEXT, processed_at TEXT, '
            . 'PRIMARY KEY (consumer, event_id))',
        );

        return TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)
                ->with([ProcessProposal::class => $process]),
            Deduplication::class => new Deduplication($pdo),
        ])->get(HandleEvent::class);
    }

    /** @param array<string, mixed> $data */
    private static function request(string $id, array $data): CloudEvent
    {
        return new CloudEvent($id, 'search', 'search.reindex.requested', $data);
    }

    /** @param StandIn|Pipeline<ReindexRequested, Resent, BrokenPipe> $resend */
    private static function handler(StandIn|Pipeline $resend): HandleEvent
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec(
            'CREATE TABLE processed_events (consumer TEXT, event_id TEXT, processed_at TEXT, '
            . 'PRIMARY KEY (consumer, event_id))',
        );

        return TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)
                ->with([ResendSearchDocuments::class => $resend]),
            Deduplication::class => new Deduplication($pdo),
        ])->get(HandleEvent::class);
    }
}
