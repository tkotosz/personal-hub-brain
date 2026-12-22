<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Worker;

use AMQPChannel;
use App\Application\EmbedMemories\Data\MemoriesEmbedded;
use App\Application\EmbedMemories\Data\MemoriesToEmbed;
use App\Application\EmbedMemories\EmbedMemories;
use App\Application\EmbedMemories\Error\EmbedderNotAnswering;
use App\Presentation\Events\HandleEvent;
use App\Presentation\Events\Subscriptions;
use Generator;
use OpenTelemetry\Context\Context;
use PDO;
use Psr\Log\LoggerInterface;
use Throwable;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpConsumer;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpPublisher;
use Tkotosz\CloudEventsOutbox\Pdo\OutboxRelay;
use Turnout\Console\Outcome;
use Turnout\Console\Tone;
use Turnout\Pipeline\Ask;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Effects;
use Turnout\Pipeline\Stop;
use Turnout\Pipelines;

/**
 * The worker's rounds, until asked to stop: the outbox sent to the broker, then the events
 * waiting on the service's queue handled, then a batch of the memories whose vectors of meaning are
 * stale embedded (the embedder is the brain's own service: when it does not answer, the batch is
 * skipped quietly and tried again a minute later; word search goes on without it). A round that
 * fails is logged and the next one tries again (a broker restarting, a database busy). After each
 * round it reports, so a stop (Ctrl+C, SIGTERM from `docker stop`) ends it between rounds.
 * Scheduled jobs (a daily purge of soft-deleted data, `PersonalHub\Sdk\Purge\PurgeRunner`) go here
 * too, when the service has them.
 */
final readonly class Work
{
    /** microseconds to wait after each event sent: 200 a second at most (personal-hub contract/search.md) */
    private const int PER_EVENT = 5000;

    /** seconds the embedding waits after the embedder did not answer */
    private const int EMBEDDER_RETRY = 60;

    public function __construct(
        private PDO $pdo,
        private AMQPChannel $channel,
        private HandleEvent $handle,
        private Pipelines $pipelines,
        private LoggerInterface $logger,
    ) {
    }

    /** @return Generator<int, Round, mixed, Outcome> */
    #[Effects]
    public function __invoke(WorkerInput $input): Generator
    {
        $relay = new OutboxRelay($this->pdo, new AmqpPublisher($this->channel));
        $consumer = new AmqpConsumer($this->channel, Subscriptions::QUEUE, Subscriptions::PATTERNS);
        $failed = new FailedRounds();
        $embedding = new EmbeddingTurns(self::EMBEDDER_RETRY);
        for ($round = 1;; ++$round) {
            $result = $this->round($relay, $consumer, $embedding);
            if ($result === null && $failed->oneMore()) {
                $this->logger->error('Worker rounds failed in a row: stopping, to start again with new connections', [
                    'rounds' => $failed->inARow(),
                ]);

                return Outcome::failure(
                    "{$failed->inARow()} rounds failed in a row: stopping, so the container starts again with new"
                    . ' connections',
                );
            }
            if ($result !== null) {
                $failed->none();
            }
            [$sent, $handled, $embedded] = $result ?? [0, 0, 0];
            if ($sent > 0) {
                usleep($sent * self::PER_EVENT);
            }
            if ($input->once || (yield from Ask::for(new Round($round, $sent, $handled, $embedded))) instanceof Stop) {
                return Outcome::text()->with(Tone::Note, "Stopped after $round rounds");
            }
            if ($sent === 0 && $handled === 0 && !$embedding->more()) {
                sleep($input->pause);
            }
        }
    }

    /**
     * A round on the root context: its spans (the outbox's queries, an event's consumer span) start
     * traces of their own, and its log lines name no trace. The worker's run has a span too (the
     * container's Observer), open as long as the worker runs: a round inside it would make the
     * worker's whole life one trace.
     *
     * @return array{int, int, int}|null how many events it sent, and handled, and how many vectors it
     *     made; null when the round failed
     */
    private function round(OutboxRelay $relay, AmqpConsumer $consumer, EmbeddingTurns $embedding): ?array
    {
        $scope = Context::getRoot()->activate();
        try {
            return $this->sendAndHandle($relay, $consumer, $embedding);
        } finally {
            $scope->detach();
        }
    }

    /** @return array{int, int, int}|null how many events it sent, and handled, and how many vectors it made; null when the round failed */
    private function sendAndHandle(OutboxRelay $relay, AmqpConsumer $consumer, EmbeddingTurns $embedding): ?array
    {
        $sent = 0;
        $handled = 0;
        $embedded = 0;
        try {
            // at most 100 of each a round, so a stop never waits long
            $sent = $relay->relay(100);
            $handled = $consumer->receive($this->handle, 100);
            $embedded = $this->embed($embedding);
        } catch (Throwable $exception) {
            $this->logger->error(
                'A worker round failed: {message}',
                ['message' => $exception->getMessage(), 'exception' => $exception],
            );

            return null;
        }
        if ($sent > 0 || $handled > 0 || $embedded > 0) {
            $this->logger->info('Worker round', ['sent' => $sent, 'handled' => $handled, 'embedded' => $embedded]);
        }

        return [$sent, $handled, $embedded];
    }

    /**
     * One batch of the stale vectors, when it is its turn (not within a minute of the embedder not
     * answering): how many vectors it made.
     *
     * @throws Throwable the store is down
     */
    private function embed(EmbeddingTurns $embedding): int
    {
        if (!$embedding->itsTurn()) {
            return 0;
        }
        $done = $this->pipelines->run(EmbedMemories::class, new MemoriesToEmbed());
        if ($done instanceof BrokenPipe) {
            throw $done->exception;
        }
        if ($done instanceof EmbedderNotAnswering) {
            if ($embedding->notAnswering()) {
                $this->logger->notice('The embedder did not answer: the vectors wait, word search goes on', [
                    'why' => $done->why,
                ]);
            }

            return 0;
        }
        $embedding->done($done->more);

        return $done->embedded;
    }
}
