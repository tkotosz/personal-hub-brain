<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresCandidates;
use App\Infrastructure\Postgres\PostgresMemoryStore;
use App\Infrastructure\Postgres\PostgresRows;
use LogicException;
use PDO;
use PHPUnit\Framework\TestCase;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;
use Tkotosz\CloudEventsOutbox\SystemClock;
use Turnout\Database\Migrations;

use function Safe\copy;
use function Safe\glob;
use function Safe\mkdir;
use function Safe\rmdir;
use function Safe\unlink;

/**
 * The tests' PostgreSQL database (`TEST_DATABASE_URL`, which `make test` sets): a schema of its own
 * for a test, with every migration run in it, dropped by `drop()` after the test. The extensions
 * live in `public` (001-extensions.sql), so the schema's search path ends there.
 */
final class TestDatabase
{
    private const string SCHEMA = 'brain_test';

    /**
     * A fresh schema with the migrations run, all or until this one; the test is skipped when there is
     * no database.
     */
    public static function migrated(?string $until = null): PDO
    {
        $url = getenv('TEST_DATABASE_URL');
        if (!is_string($url) || $url === '') {
            TestCase::markTestSkipped('No PostgreSQL: set TEST_DATABASE_URL');
        }
        $pdo = Connection::fromUrl($url);
        $pdo->exec(sprintf(
            'DROP SCHEMA IF EXISTS %1$s CASCADE; CREATE SCHEMA %1$s; SET search_path TO %1$s, public',
            self::SCHEMA,
        ));
        self::migrate($pdo, $until);

        return $pdo;
    }

    /** The migrations not run yet, run: all, or until this one. */
    public static function migrate(PDO $pdo, ?string $until = null): void
    {
        $all = dirname(__DIR__, 2) . '/migrations';
        if ($until === null) {
            new Migrations($pdo, $all)->run();

            return;
        }
        $some = sys_get_temp_dir() . '/brain-migrations-' . uniqid();
        mkdir($some);
        try {
            foreach (glob("{$all}/*.sql") as $file) {
                if (basename($file, '.sql') <= $until) {
                    copy($file, $some . '/' . basename($file));
                }
            }
            new Migrations($pdo, $some)->run();
        } finally {
            array_map(unlink(...), glob("{$some}/*.sql"));
            rmdir($some);
        }
    }

    /** Another connection to the same database and schema, for what two transactions do to each other. */
    public static function connection(): PDO
    {
        $url = getenv('TEST_DATABASE_URL');
        if (!is_string($url) || $url === '') {
            TestCase::markTestSkipped('No PostgreSQL: set TEST_DATABASE_URL');
        }
        $pdo = Connection::fromUrl($url);
        $pdo->exec(sprintf('SET search_path TO %s, public', self::SCHEMA));

        return $pdo;
    }

    /** The PostgreSQL memory store on this database, announcing into its outbox table. */
    public static function store(PDO $pdo, ?PostgresRows $rows = null): PostgresMemoryStore
    {
        return new PostgresMemoryStore($pdo, $rows ?? new PostgresRows($pdo), new SystemClock(), self::events($pdo));
    }

    /** The PostgreSQL candidates on this database, announcing into its outbox table. */
    public static function candidates(PDO $pdo): PostgresCandidates
    {
        return new PostgresCandidates($pdo, new SystemClock(), self::events($pdo));
    }

    /** What a store records its announcements with: the outbox table of this database, as the service's `brain`. */
    public static function events(PDO $pdo): EventRecorder
    {
        return new EventRecorder(new PdoOutbox($pdo), 'brain');
    }

    /**
     * What the outbox holds, sorted by type and subject (events recorded in the same millisecond
     * have no order of their own).
     *
     * @return list<array{type: string, subject: string, data: array<mixed>}>
     */
    public static function outbox(PDO $pdo): array
    {
        $statement = $pdo->query('SELECT event FROM outbox');
        $events = [];
        foreach ($statement === false ? [] : $statement->fetchAll(PDO::FETCH_COLUMN) as $json) {
            $event = json_decode(is_string($json) ? $json : '', true, flags: JSON_THROW_ON_ERROR);
            if (!is_array($event) || !is_string($event['type'] ?? null) || !is_string($event['subject'] ?? null)) {
                throw new LogicException('An outbox event without a type and a subject');
            }
            $data = $event['data'] ?? [];
            $events[] = [
                'type' => $event['type'],
                'subject' => $event['subject'],
                'data' => is_array($data) ? $data : [],
            ];
        }
        usort($events, static fn (array $a, array $b): int => [$a['type'], $a['subject']]
            <=> [$b['type'], $b['subject']]);

        return $events;
    }

    public static function drop(PDO $pdo): void
    {
        $pdo->exec(sprintf('DROP SCHEMA IF EXISTS %s CASCADE', self::SCHEMA));
    }
}
