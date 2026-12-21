<?php

declare(strict_types=1);

namespace App\Presentation\Events;

use App\Application\Intake\IntakeRun;
use App\Application\ProcessProposal\Data\ProposalToProcess;
use App\Application\ProcessProposal\ProcessProposal;
use App\Application\ResendSearchDocuments\Data\ReindexRequested;
use App\Application\ResendSearchDocuments\Data\Resent;
use App\Application\ResendSearchDocuments\ResendSearchDocuments;
use CloudEvents\V1\CloudEventInterface;
use OpenTelemetry\API\Globals;
use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use Tkotosz\CloudEventsOutbox\Pdo\Deduplication;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/**
 * The way in for events: each event the worker takes from the queue, handled once (deduplicated by
 * its id, in the work's transaction) by the use case for its type, inside a consumer span that
 * continues the trace of the change that recorded it. A use case's `BrokenPipe` is to throw, so
 * the message goes back on the queue and is tried again in a later round.
 */
final readonly class HandleEvent
{
    public function __construct(
        private Pipelines $pipelines,
        private Deduplication $once,
        private LoggerInterface $logger,
    ) {
    }

    /** @throws Throwable what the work throws: the event stays on the queue */
    public function __invoke(CloudEventInterface $event): void
    {
        $parent = TraceContextPropagator::getInstance()->extract(array_filter([
            'traceparent' => $event->getExtension('traceparent'),
            'tracestate' => $event->getExtension('tracestate'),
        ], is_string(...)));
        $span = Globals::tracerProvider()->getTracer('brain')
            ->spanBuilder('consume ' . $event->getType())
            ->setSpanKind(SpanKind::KIND_CONSUMER)
            ->setParent($parent)
            ->startSpan();
        $scope = $span->activate();
        try {
            $ran = $this->once->once(Subscriptions::QUEUE, $event, $this->work(...));
            $this->logger->info($ran ? 'Event handled' : 'Event seen before: skipped', [
                'eventType' => $event->getType(),
                'eventId' => $event->getId(),
            ]);
        } catch (Throwable $exception) {
            $span->recordException($exception);
            $span->setStatus(StatusCode::STATUS_ERROR, $exception->getMessage());
            throw $exception;
        } finally {
            $scope->detach();
            $span->end();
        }
    }

    /**
     * The reindex the search service asks for (`{ reindexId, services }`). A request for other
     * services, or a malformed one, is logged and left alone.
     */
    private function reindex(CloudEventInterface $event): mixed
    {
        $data = $event->getData();
        if (!is_array($data) || !is_string($data['reindexId'] ?? null)) {
            $this->logger->warning('A reindex request without a reindexId: left alone', ['eventId' => $event->getId()]);

            return null;
        }
        $services = $data['services'] ?? null;
        $result = $this->pipelines->run(ResendSearchDocuments::class, new ReindexRequested(
            $data['reindexId'],
            is_array($services) ? array_values(array_filter($services, is_string(...))) : null,
        ));
        if ($result instanceof Resent && $result->count === null) {
            $this->logger->info('A reindex asked of other services: left alone', ['reindexId' => $data['reindexId']]);
        }

        return $result;
    }

    /**
     * The brain's own `brain.proposal.received` (`{ proposalId, candidateId }`): the intake decides
     * the proposal's candidate. One without a proposalId is logged and left alone.
     */
    private function proposalReceived(CloudEventInterface $event): mixed
    {
        $data = $event->getData();
        if (!is_array($data) || !is_string($data['proposalId'] ?? null)) {
            $this->logger->warning('A received proposal without a proposalId: left alone', [
                'eventId' => $event->getId(),
            ]);

            return null;
        }
        $run = $this->pipelines->run(ProcessProposal::class, new ProposalToProcess($data['proposalId']));
        if ($run instanceof IntakeRun && $run->failed() > 0) {
            $this->logger->warning('The intake could not carry out a proposal', [
                'proposalId' => $data['proposalId'],
                'error' => $run->firstError,
            ]);
        }

        return $run;
    }

    /** @throws RuntimeException when the use case's store is down */
    private function work(CloudEventInterface $event): void
    {
        $result = match ($event->getType()) {
            'search.reindex.requested' => $this->reindex($event),
            'brain.proposal.received' => $this->proposalReceived($event),
            default => $this->unbound($event), // bound by mistake: nothing to do
        };
        if ($result instanceof BrokenPipe) {
            throw new RuntimeException(
                "Handling {$event->getType()} broke: {$result->exception->getMessage()}",
                0,
                $result->exception,
            );
        }
    }

    private function unbound(CloudEventInterface $event): mixed
    {
        $this->logger->notice('Event of a type the brain does not handle', ['eventType' => $event->getType()]);

        return null;
    }
}
