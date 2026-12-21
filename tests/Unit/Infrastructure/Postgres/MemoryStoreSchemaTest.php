<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Postgres;

use App\Tests\Support\TestDatabase;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The memory store's rules the database keeps (migrations/002-change-log.sql,
 * 003-memory-store.sql), on the tests' own database: no change outside an action of the change
 * log, who may make a row, the minds, links between them, one memory per address in a mind.
 */
final class MemoryStoreSchemaTest extends TestCase
{
    private const string FIRST = '01a27107-0000-7000-8000-000000000001';
    private const string SECOND = '01a27107-0000-7000-8000-000000000002';

    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::migrated();
    }

    protected function tearDown(): void
    {
        TestDatabase::drop($this->pdo);
    }

    /** @return iterable<string, array{string}> */
    public static function tables(): iterable
    {
        yield 'memories' => ["INSERT INTO memories (mind, id, kind, title, origin, recorded_at, properties, made_by)"
            . " VALUES ('owner', gen_random_uuid(), 'note', 'Sneaked in', 'a test', now(), '{}', 'owner')"];
        yield 'notes' => ["UPDATE memory_notes SET text = 'changed'"];
        yield 'references' => ['DELETE FROM memory_references'];
        yield 'aliases' => ["UPDATE memory_aliases SET alias = 'changed'"];
        yield 'links' => ['DELETE FROM memory_links'];
    }

    #[DataProvider('tables')]
    public function testAChangeOutsideAnActionIsRefused(string $change): void
    {
        $this->inAction(function (): void {
            $this->memory('owner', self::FIRST);
            $this->memory('owner', self::SECOND);
            $this->pdo->exec("INSERT INTO memory_notes VALUES ('owner', gen_random_uuid(), '" . self::FIRST
                . "', 'a note', 'owner', now())");
            $this->pdo->exec("INSERT INTO memory_references VALUES ('owner', gen_random_uuid(), '" . self::FIRST
                . "', 'hub://activities/1', '{}', null, null, 'owner', now())");
            $this->pdo->exec("INSERT INTO memory_aliases VALUES ('owner', gen_random_uuid(), '" . self::FIRST
                . "', 'an alias', 'owner')");
            $this->link('owner', self::FIRST, 'owner', self::SECOND, 'related');
        });

        $this->expectException(PDOException::class);
        $this->expectExceptionMessageIsOrContains(
            'outside an action: every change belongs to an action of the change log',
        );
        $this->pdo->exec($change);
    }

    public function testEveryActorMakesRowsAndActs(): void
    {
        foreach (['owner', 'claude', 'automations', 'system'] as $actor) {
            $id = $this->inAction(fn (): string => $this->memory('owner', null, $actor), $actor);
            self::assertNotSame('', $id);
        }

        $this->expectException(PDOException::class);
        $this->inAction(fn (): string => $this->memory('owner', null, 'rules'));
    }

    public function testALinkMayLeadIntoTheOtherMindButNotToItsOwnMemory(): void
    {
        $this->inAction(function (): void {
            $this->memory('owner', self::FIRST);
            $this->memory('claude', self::FIRST);
            $this->link('claude', self::FIRST, 'owner', self::FIRST, 'about');
            $this->link('owner', self::FIRST, 'claude', self::FIRST, 'merged_into');
        });
        self::assertSame(1, $this->rows("SELECT count(*) FROM memory_links_claude"));
        self::assertSame(1, $this->rows("SELECT count(*) FROM memory_links_owner"));

        $this->expectException(PDOException::class);
        $this->inAction(fn () => $this->link('owner', self::FIRST, 'owner', self::FIRST, 'related'));
    }

    public function testAnAddressBelongsToOneMemoryInAMind(): void
    {
        $this->inAction(function (): void {
            $this->memory('owner', self::FIRST);
            $this->memory('owner', self::SECOND);
            $this->memory('claude', self::FIRST);
            $this->pdo->exec("INSERT INTO memory_references VALUES ('owner', gen_random_uuid(), '" . self::FIRST
                . "', 'hub://files/7', '{}', null, null, 'owner', now())");
            $this->pdo->exec("INSERT INTO memory_references VALUES ('claude', gen_random_uuid(), '" . self::FIRST
                . "', 'hub://files/7', '{}', null, null, 'claude', now())");
        });

        $this->expectException(PDOException::class);
        $this->inAction(fn () => $this->pdo->exec("INSERT INTO memory_references VALUES ('owner', gen_random_uuid(), '"
            . self::SECOND . "', 'hub://files/7', '{}', null, null, 'owner', now())"));
    }

    public function testAMemoryWhosePropertiesBreakItsKindsRulesIsRefused(): void
    {
        $this->expectException(PDOException::class);
        $this->expectExceptionMessageIsOrContains('memories_check');
        $this->inAction(fn () => $this->pdo->exec(
            'INSERT INTO memories (mind, id, kind, title, origin, recorded_at, properties, made_by)'
            . " VALUES ('owner', gen_random_uuid(), 'activity', 'A ride', 'a test', now(),"
            . " '{\"distance_m\": 1}', 'owner')",
        ));
    }

    public function testAMindIsOneOfTwo(): void
    {
        $this->expectException(PDOException::class);
        $this->inAction(fn (): string => $this->memory('somebody', self::FIRST));
    }

    /**
     * @template T
     * @param callable(): T $change
     * @return T
     */
    private function inAction(callable $change, string $actor = 'owner'): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $action = $this->value('SELECT gen_random_uuid()::text');
            $this->pdo->prepare('INSERT INTO actions (id, actor, reason, at) VALUES (?, ?, ?, now())')
                ->execute([$action, $actor, 'a test']);
            $this->pdo->prepare("SELECT set_config('brain.action_id', ?, true)")->execute([$action]);
            $result = $change();
            $this->pdo->commit();

            return $result;
        } catch (PDOException $exception) {
            $this->pdo->rollBack();
            throw $exception;
        }
    }

    private function memory(string $mind, ?string $id, string $madeBy = 'owner'): string
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO memories (mind, id, kind, title, origin, recorded_at, properties, made_by)'
            . " VALUES (?, coalesce(?::uuid, gen_random_uuid()), 'note', 'A memory', 'a test', now(), '{}', ?)"
            . ' RETURNING id',
        );
        $statement->execute([$mind, $id, $madeBy]);

        return (string) $statement->fetchColumn();
    }

    private function link(string $mind, string $from, string $toMind, string $to, string $type): void
    {
        $this->pdo->prepare(
            'INSERT INTO memory_links (mind, id, from_id, to_mind, to_id, type, status, made_by, made_at)'
            . " VALUES (?, gen_random_uuid(), ?, ?, ?, ?, 'confirmed', 'owner', now())",
        )->execute([$mind, $from, $toMind, $to, $type]);
    }

    private function rows(string $query): int
    {
        $rows = $this->value($query);
        self::assertIsInt($rows);

        return $rows;
    }

    private function value(string $query): mixed
    {
        $statement = $this->pdo->prepare($query);
        $statement->execute();

        return $statement->fetchColumn();
    }
}
