<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Postgres;

use App\Domain\ChangeLog\Action;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Mind;
use App\Infrastructure\Postgres\PostgresAtomically;
use App\Presentation\Events\Subscriptions;
use App\Tests\Support\TestDatabase;
use App\Tests\Support\TestRows;
use CloudEvents\V1\CloudEvent;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;
use Tkotosz\CloudEventsOutbox\Pdo\Deduplication;

/**
 * The store's writes inside the event handler's transaction (the one the deduplication opens): they
 * join it rather than opening their own, and roll back with it.
 */
final class StoreInEventHandlerTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::migrated();
    }

    protected function tearDown(): void
    {
        TestDatabase::drop($this->pdo);
    }

    public function testAResendRunsInTheHandlersTransaction(): void
    {
        $store = TestDatabase::store($this->pdo);
        $store->record(self::action($store), [
            RowChange::add(Table::Memories, TestRows::memory(TestRows::id('01a20e66-74dc-7c08-bbe1-507e47e85ecc'))),
        ]);
        $this->pdo->exec('DELETE FROM outbox');

        $ran = new Deduplication($this->pdo)->once(
            Subscriptions::QUEUE,
            self::reindex('e1'),
            static function () use ($store): void {
                $store->resendSearchDocuments('r1');
            },
        );

        self::assertTrue($ran);
        self::assertSame(
            ['brain.searchDocument.updated', 'brain.searchReindex.completed'],
            array_column(TestDatabase::outbox($this->pdo), 'type'),
        );
        self::assertFalse($this->pdo->inTransaction(), 'the handler committed its transaction');
    }

    public function testARecordRollsBackWithTheHandlersTransaction(): void
    {
        $store = TestDatabase::store($this->pdo);
        $memory = TestRows::id('01a20e66-74dc-7c08-bbe1-507e47e85ecc');

        try {
            new Deduplication($this->pdo)->once(
                Subscriptions::QUEUE,
                self::reindex('e2'),
                static function () use ($store, $memory): never {
                    $store->record(self::action($store), [RowChange::add(Table::Memories, TestRows::memory($memory))]);
                    throw new RuntimeException('the handler fails after the change');
                },
            );
            self::fail('The handler should have thrown');
        } catch (RuntimeException $e) {
            self::assertSame('the handler fails after the change', $e->getMessage());
        }

        self::assertSame([], TestDatabase::outbox($this->pdo));
        self::assertSame(0, self::rowsIn($this->pdo, 'SELECT count(*) FROM memories'));
    }

    public function testAFailedWriteIsUndoneAloneAndTheHandlersTransactionGoesOn(): void
    {
        $store = TestDatabase::store($this->pdo);
        $atomically = new PostgresAtomically($this->pdo);
        $memory = TestRows::id('01a20e66-74dc-7c08-bbe1-507e47e85ecc');
        $other = TestRows::id('01a20e66-74dc-7c08-bbe1-507e47e85ece');
        $ref = new MemoryRef(Mind::Owner, $memory);
        // two names that differ only in case: the database holds a name once in any case
        $names = [
            RowChange::add(Table::Aliases, TestRows::alias($store->nextId(), $ref, ['alias' => 'Ride'])),
            RowChange::add(Table::Aliases, TestRows::alias($store->nextId(), $ref, ['alias' => 'ride'])),
        ];

        $ran = new Deduplication($this->pdo)->once(
            Subscriptions::QUEUE,
            self::reindex('e3'),
            static function () use ($store, $atomically, $memory, $other, $names): void {
                try {
                    $atomically->run(static fn (): mixed => $store->record(
                        self::action($store),
                        [RowChange::add(Table::Memories, TestRows::memory($memory)), ...$names],
                    ));
                    self::fail('The write should have failed');
                } catch (RuntimeException) {
                    // the failure is handled: the transaction is still usable
                }
                $store->record(self::action($store), [RowChange::add(Table::Memories, TestRows::memory($other))]);
            },
        );

        self::assertTrue($ran);
        self::assertSame(1, self::rowsIn($this->pdo, 'SELECT count(*) FROM memories'));
        self::assertSame(
            1,
            self::rowsIn($this->pdo, "SELECT count(*) FROM memories WHERE id = '{$other->asString()}'"),
            'only the write after the failed one is kept',
        );
    }

    private static function reindex(string $id): CloudEvent
    {
        return new CloudEvent($id, 'search', 'search.reindex.requested', ['reindexId' => 'r1', 'services' => null]);
    }

    private static function rowsIn(PDO $pdo, string $sql): int
    {
        $statement = $pdo->query($sql);
        $count = $statement === false ? null : $statement->fetchColumn();

        return is_int($count) ? $count : -1;
    }

    private static function action(MemoryStore $store): Action
    {
        return new Action($store->nextId(), Maker::Owner, 'a test action', 'a test', new DateTimeImmutable(), null);
    }
}
