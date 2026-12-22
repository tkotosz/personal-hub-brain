<?php

declare(strict_types=1);

use App\Application\AnswerProposal\RememberAnswer;
use App\Application\AnswerProposal\RememberAsFilterRule;
use App\Application\GetMemory\ReadModel\MemoryViews;
use App\Application\Intake\BuiltInRules;
use App\Application\Intake\ByFilterRules;
use App\Application\Intake\Classifiers;
use App\Application\Intake\KnownReference;
use App\Application\ListMemories\ReadModel\MemoryList;
use App\Application\RecentActions\ReadModel\ActionHistory;
use App\Application\SearchMemories\ReadModel\MemorySearch;
use App\Domain\Guidance\GuidanceBook;
use App\Domain\Intake\Atomically;
use App\Domain\Intake\Candidates;
use App\Domain\Intake\FilterRules;
use App\Domain\Meaning\Embedder;
use App\Domain\Meaning\MemoryVectors;
use App\Domain\Meaning\TextModel;
use App\Domain\Memory\MemoryStore;
use App\Domain\Voting\VoteBook;
use App\Infrastructure\Embedder\E5Model;
use App\Infrastructure\Embedder\HttpEmbedder;
use App\Infrastructure\Events\CorrelationIdExtension;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresActionHistory;
use App\Infrastructure\Postgres\PostgresAtomically;
use App\Infrastructure\Postgres\PostgresCandidates;
use App\Infrastructure\Postgres\PostgresFilterRules;
use App\Infrastructure\Postgres\PostgresGuidanceBook;
use App\Infrastructure\Postgres\PostgresMemoryList;
use App\Infrastructure\Postgres\PostgresMemorySearch;
use App\Infrastructure\Postgres\PostgresMemoryStore;
use App\Infrastructure\Postgres\PostgresMemoryVectors;
use App\Infrastructure\Postgres\PostgresMemoryViews;
use App\Infrastructure\Postgres\PostgresVoteBook;
use App\Presentation\Cli\Cli;
use App\Presentation\Http\Api;
use App\Presentation\Http\Middleware;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use OpenTelemetry\API\Globals;
use PersonalHub\Sdk\Actor\Actor;
use PersonalHub\Sdk\Actor\ActorExtension;
use PersonalHub\Sdk\Correlation\CorrelationId;
use PersonalHub\Sdk\Logging\LogContext;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpUrl;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\Deduplication;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;
use Tkotosz\CloudEventsOutbox\SystemClock;
use Tkotosz\CloudEventsOutbox\TraceContext;
use Tkotosz\Container\Container;
use Turnout\Application;
use Turnout\Console\Commands;
use Turnout\Environment;
use Turnout\Http\Middlewares;
use Turnout\OpenTelemetry\Spans;
use Turnout\Pipeline\Observer;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

// What autowiring can't handle: every other class is created from its constructor. The settings
// come from environment variables (personal-hub's bin/add-service writes DATABASE_URL and
// MESSAGE_BROKER_URL into .env.docker; compose.yaml passes them on).

// a setting the service cannot run without
$required = static fn (Container $c, string $name): string => $c->get(Environment::class)->variable($name)
    ?? throw new LogicException("$name is not set (personal-hub's bin/add-service writes it; make setup)");

return [
    // the service over HTTP, the middleware every request goes through first, its console commands
    Application::class => Api::class,
    Middlewares::class => Middleware::class,
    Commands::class => Cli::class,

    // its database and the message broker (the broker only for the worker and the migrations)
    PDO::class => static fn (Container $c): PDO => Connection::fromUrl($required($c, 'DATABASE_URL')),
    AMQPChannel::class => static fn (Container $c): AMQPChannel => AmqpUrl::channel(
        $required($c, 'MESSAGE_BROKER_URL'),
    ),

    // the memories and the change log, in PostgreSQL; the read models of the same tables
    MemoryStore::class => PostgresMemoryStore::class,
    MemoryViews::class => PostgresMemoryViews::class,
    MemoryList::class => PostgresMemoryList::class,
    ActionHistory::class => PostgresActionHistory::class,
    MemorySearch::class => PostgresMemorySearch::class,
    // each memory's vector of meaning, kept up to date by the worker
    MemoryVectors::class => PostgresMemoryVectors::class,
    // what hub services propose, waiting for the intake
    Candidates::class => PostgresCandidates::class,
    // a decision's memory write and its candidate's new state, in one transaction
    Atomically::class => PostgresAtomically::class,
    ClockInterface::class => SystemClock::class,
    // the owner's filter rules, in the change log's tables
    FilterRules::class => PostgresFilterRules::class,
    // which memories guide the agents, with the text the owner approved
    GuidanceBook::class => PostgresGuidanceBook::class,
    // the votes on memories, which decide the core
    VoteBook::class => PostgresVoteBook::class,
    // what an answer remembers: a filter rule, by the caller
    RememberAnswer::class => RememberAsFilterRule::class,
    // the intake's classifiers, in the order they decide: the first that decides wins
    Classifiers::class => static fn (Container $c): Classifiers => new Classifiers([
        $c->get(KnownReference::class),
        $c->get(ByFilterRules::class),
        $c->get(BuiltInRules::class),
    ]),

    // the embedder (texts in, their meaning out): the app and the worker ask the `embedder` service
    // over the brain's network (EMBEDDER_URL); a question may take 2 seconds (a search goes on by
    // words without it), a batch of passages 5 minutes. The model itself runs only inside that
    // service (`embedder:serve`): its files are in the image (var/model), the libraries it calls
    // are the image's own; EMBEDDER_THREADS sets its inference threads (2, as its container's cpus).
    HttpClientInterface::class => static fn (): HttpClientInterface => HttpClient::create(),
    Embedder::class => static fn (Container $c): Embedder => new HttpEmbedder(
        $c->get(HttpClientInterface::class),
        $required($c, 'EMBEDDER_URL'),
        2.0,
        300.0,
    ),
    TextModel::class => static fn (Container $c): TextModel => new E5Model(
        dirname(__DIR__) . '/var/model',
        '/usr/lib/libonnxruntime.so.1',
        '/usr/local/lib/libtokenizers.so',
        max(1, (int) ($c->get(Environment::class)->variable('EMBEDDER_THREADS') ?? 2)),
    ),

    // events: recorded in the outbox table in the change's transaction, with the trace and the
    // request's correlation id; handled once per event (Deduplication)
    EventRecorder::class => static fn (Container $c): EventRecorder => new EventRecorder(
        new PdoOutbox($c->get(PDO::class)),
        'brain',
        [new TraceContext(), $c->get(CorrelationIdExtension::class), $c->get(ActorExtension::class)],
    ),
    // who does what is being done (personal-hub contract/events.md): the request's client, or
    // `system` outside a request
    Actor::class => static fn (): Actor => new Actor(),
    Deduplication::class => static fn (Container $c): Deduplication => new Deduplication($c->get(PDO::class)),

    // log lines: JSON on the error output, with service, level, correlationId and traceId
    // (personal-hub contract); LOG_LEVEL sets the lowest level written (info by default). The
    // kernel logs a step that threw with this logger (Turnout's LogFailures): its run's id
    // (`runId`, the name of the run's file in var/traces) is copied beside traceId, under "extra"
    CorrelationId::class => static fn (): CorrelationId => new CorrelationId(),
    LoggerInterface::class => static fn (Container $c): LoggerInterface => new Logger(
        'brain',
        [new StreamHandler('php://stderr', match ($c->get(Environment::class)->variable('LOG_LEVEL')) {
            'debug' => Level::Debug,
            'notice' => Level::Notice,
            'warning' => Level::Warning,
            'error' => Level::Error,
            default => Level::Info,
        })->setFormatter(new JsonFormatter())],
        [
            new LogContext($c->get(CorrelationId::class), 'brain'),
            static fn (LogRecord $record): LogRecord => is_string($record->context['runId'] ?? null)
                ? $record->with(extra: [...$record->extra, 'runId' => $record->context['runId']])
                : $record,
        ],
    ),

    // the runs where something broke (a step threw), kept to replay (README "Failed runs"):
    // without values (they may hold personal data), at most 200 a pipeline, the oldest removed
    // first, in var/traces (a volume in compose.yaml). The tests keep none (TestContainer).
    Traces::class => static fn (): Traces => new Traces(
        dirname(__DIR__) . '/var/traces',
        Keep::Failures,
        values: false,
        most: 200,
        root: dirname(__DIR__),
    ),

    // a span for every run and each of its stages (tkotosz/turnout-opentelemetry), from the
    // tracer provider OpenTelemetry's autoloading set up (OTEL_* in compose.yaml): a run's span
    // is a child of the span current when it starts (the request's, an event's consumer span)
    Observer::class => static fn (): Observer => new Spans(Globals::tracerProvider()->getTracer('turnout')),
];
