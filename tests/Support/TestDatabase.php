<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Infrastructure\Postgres\Connection;
use PDO;
use PHPUnit\Framework\TestCase;
use Turnout\Database\Migrations;

/**
 * The tests' PostgreSQL database (`TEST_DATABASE_URL`, which `make test` sets): a schema of its own
 * for a test, with every migration run in it, dropped by `drop()` after the test. The extensions
 * live in `public` (001-extensions.sql), so the schema's search path ends there.
 */
final class TestDatabase
{
    private const string SCHEMA = 'brain_test';

    /** A fresh schema with the migrations run; the test is skipped when there is no database. */
    public static function migrated(): PDO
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
        new Migrations($pdo, dirname(__DIR__, 2) . '/migrations')->run();

        return $pdo;
    }

    public static function drop(PDO $pdo): void
    {
        $pdo->exec(sprintf('DROP SCHEMA IF EXISTS %s CASCADE', self::SCHEMA));
    }
}
