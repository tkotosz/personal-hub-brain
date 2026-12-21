<?php

declare(strict_types=1);

namespace App\Presentation\Events;

use CloudEvents\V1\CloudEventInterface;
use OpenTelemetry\API\Globals;
use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use Psr\Log\LoggerInterface;
use Throwable;
use Tkotosz\CloudEventsOutbox\Pdo\Deduplication;

/**
 * The way in for events: each event the worker takes from the queue, handled once (deduplicated by
 * its id, in the work's transaction) by the use case for its type, inside a consumer span that
 * continues the trace of the change that recorded it. A use case's `BrokenPipe` is to throw, so
 * the message goes back on the queue and is tried again in a later round.
 */
final readonly class HandleEvent
{
    public function __construct(private Deduplication $once, private LoggerInterface $logger)
    {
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
     * The use case for the event's type. None is bound yet (Subscriptions::PATTERNS): an event
     * that arrives all the same is bound by mistake, and nothing is done.
     */
    private function work(CloudEventInterface $event): void
    {
        $this->logger->notice('Event of a type the brain does not handle', ['eventType' => $event->getType()]);
    }
}
