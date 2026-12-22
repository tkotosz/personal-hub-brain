<?php

declare(strict_types=1);

namespace App\Tests;

use App\Application\GetMemory\ReadModel\MemoryViews;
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
use App\Infrastructure\Memory\InMemoryActionHistory;
use App\Infrastructure\Memory\InMemoryAtomically;
use App\Infrastructure\Memory\InMemoryCandidates;
use App\Infrastructure\Memory\InMemoryFilterRules;
use App\Infrastructure\Memory\InMemoryGuidanceBook;
use App\Infrastructure\Memory\InMemoryMemoryList;
use App\Infrastructure\Memory\InMemoryMemorySearch;
use App\Infrastructure\Memory\InMemoryMemoryStore;
use App\Infrastructure\Memory\InMemoryMemoryVectors;
use App\Infrastructure\Memory\InMemoryMemoryViews;
use App\Infrastructure\Memory\InMemoryVoteBook;
use App\Tests\Support\SettableClock;
use App\Tests\Support\TestEmbedder;
use App\Tests\Support\TestTextModel;
use PDO;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Tkotosz\Container\Container;
use Turnout\Kernel;
use Turnout\Trace\Traces;

/**
 * The application's own container (config/services.php, as the kernel boots it) with the in-memory
 * memory store and its read models in place of PostgreSQL, and an SQLite database in memory with
 * the tables what reads the database directly reads (health, metrics): what the application tests
 * (Behat calls `create()` for each scenario, behat.php), the port tests and the end-to-end tests
 * run on. No broker: nothing here sends or takes events.
 */
final class TestContainer
{
    private function __construct()
    {
    }

    /** @param array<string, string|object|null> $services more to put in place (a port test's stand-ins) */
    public static function create(array $services = []): Container
    {
        return self::kernel($services)->container();
    }

    /** @param array<string, string|object|null> $services */
    public static function kernel(array $services = []): Kernel
    {
        $memories = new InMemoryMemoryStore();
        $candidates = new InMemoryCandidates();
        $rules = new InMemoryFilterRules($memories);
        $clock = new SettableClock();
        $embedder = new TestEmbedder();

        return Kernel::boot(dirname(__DIR__), [
            InMemoryMemoryStore::class => $memories,
            MemoryStore::class => $memories,
            MemoryViews::class => new InMemoryMemoryViews($memories),
            MemoryList::class => new InMemoryMemoryList($memories),
            ActionHistory::class => new InMemoryActionHistory($memories),
            MemorySearch::class => new InMemoryMemorySearch($memories),
            MemoryVectors::class => new InMemoryMemoryVectors($memories),
            InMemoryCandidates::class => $candidates,
            Candidates::class => $candidates,
            Atomically::class => new InMemoryAtomically(),
            InMemoryFilterRules::class => $rules,
            FilterRules::class => $rules,
            GuidanceBook::class => new InMemoryGuidanceBook($memories),
            VoteBook::class => new InMemoryVoteBook($memories),
            // the time a scenario sets ("the time is ..."); the real time until it does
            SettableClock::class => $clock,
            ClockInterface::class => $clock,
            PDO::class => self::database(),
            // the embedder the app and the worker ask: a stand-in (a scenario says which words mean the same)
            TestEmbedder::class => $embedder,
            Embedder::class => $embedder,
            // the model inside the embedder: a stand-in (the real one is in the image only)
            TextModel::class => new TestTextModel(),
            // what the service logs, kept out of the tests' output
            LoggerInterface::class => new NullLogger(),
            // no runs kept: a test's failures are its own output
            Traces::class => null,
            ...$services,
        ]);
    }

    /** SQLite in memory with the tables the health and metrics endpoints read. */
    public static function database(): PDO
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE memories (id TEXT PRIMARY KEY)');
        $pdo->exec('CREATE TABLE outbox (id TEXT PRIMARY KEY)');

        return $pdo;
    }
}
