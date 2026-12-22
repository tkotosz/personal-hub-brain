<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\RecentActions\ReadModel\ActionHistory;
use App\Application\RecentActions\ReadModel\ActionSummary;
use App\Domain\ChangeLog\Action;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Mind;
use App\Infrastructure\Memory\InMemoryActionHistory;
use App\Infrastructure\Memory\InMemoryMemoryStore;
use App\Infrastructure\Postgres\PostgresActionHistory;
use App\Infrastructure\Postgres\PostgresMemoryStore;
use App\Infrastructure\Postgres\PostgresRows;
use App\Tests\Support\TestDatabase;
use App\Tests\Support\TestRows;
use Closure;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Tkotosz\CloudEventsOutbox\SystemClock;

/**
 * RecentActions' read model, in memory and in PostgreSQL, over actions its memory store recorded:
 * newest first by the order recorded (not by id), a page at a time after an action, each with the
 * rows it changed and the undo that took it back. PostgreSQL runs when `TEST_DATABASE_URL` is set
 * (`make test` sets it), in a schema of its own (`TestDatabase`).
 */
final class ActionHistoryTest extends TestCase
{
    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): array{MemoryStore, ActionHistory}}> */
    public static function histories(): iterable
    {
        yield 'in memory' => [static function (): array {
            $store = new InMemoryMemoryStore();

            return [$store, new InMemoryActionHistory($store)];
        }];
        yield 'PostgreSQL' => [static function (): array {
            $pdo = self::$pdo = TestDatabase::migrated();

            return [
                TestDatabase::store($pdo),
                new PostgresActionHistory($pdo),
            ];
        }];
    }

    protected function tearDown(): void
    {
        if (self::$pdo !== null) {
            TestDatabase::drop(self::$pdo);
            self::$pdo = null;
        }
    }

    /** @param Closure(): array{MemoryStore, ActionHistory} $make */
    #[DataProvider('histories')]
    public function testTheActionsComeNewestFirstInTheOrderRecordedNotByIdWithWhatEachDid(Closure $make): void
    {
        [$store, $history] = $make();
        $lowerId = $store->nextId();
        $higherId = $store->nextId();
        $firstRecorded = new Action($higherId, Maker::Owner, 'recorded first', null, self::at(), null);
        $store->record($firstRecorded, [self::memory($store), self::memory($store)]);
        $secondRecorded = new Action($lowerId, Maker::Claude, 'recorded second', 'the phone', self::at(), null);
        $store->record($secondRecorded, [self::memory($store)]);
        $undo = new Action($store->nextId(), Maker::Owner, 'undo: recorded first', null, self::at(), $higherId);
        $store->record($undo, [self::memory($store)]);

        $page = $history->page(Maker::Owner, 10, null);

        self::assertSame(
            ['undo: recorded first', 'recorded second', 'recorded first'],
            array_map(static fn (ActionSummary $summary): string => $summary->action->reason, $page->actions),
        );
        self::assertFalse($page->hasNextPage);
        self::assertSame(3, $page->total);
        [$theUndo, $second, $first] = $page->actions;
        self::assertSame([1, 1, 2], [$theUndo->changedRows, $second->changedRows, $first->changedRows]);
        self::assertEquals($higherId, $theUndo->action->undoes);
        self::assertNull($theUndo->undoneBy);
        self::assertEquals($undo->id, $first->undoneBy);
        self::assertNull($second->undoneBy);
        self::assertSame(Maker::Claude, $second->action->actor);
        self::assertSame('the phone', $second->action->context);
        self::assertNull($first->action->context);
        self::assertEquals($lowerId, $second->action->id);
        self::assertSame($firstRecorded->at->getTimestamp(), $first->action->at->getTimestamp());
    }

    /** @param Closure(): array{MemoryStore, ActionHistory} $make */
    #[DataProvider('histories')]
    public function testAPageGoesOnAfterAnActionAndSaysWhetherOlderOnesFollow(Closure $make): void
    {
        [$store, $history] = $make();
        $ids = [];
        foreach (['one', 'two', 'three', 'four', 'five'] as $reason) {
            $action = new Action($store->nextId(), Maker::Owner, $reason, null, self::at(), null);
            $store->record($action, [self::memory($store)]);
            $ids[$reason] = $action->id;
        }
        $first = $history->page(Maker::Owner, 2, null);
        $second = $history->page(Maker::Owner, 2, $ids['four']);
        $third = $history->page(Maker::Owner, 2, $ids['two']);

        self::assertSame(['five', 'four'], self::reasons($first->actions));
        self::assertTrue($first->hasNextPage);
        self::assertSame(['three', 'two'], self::reasons($second->actions));
        self::assertTrue($second->hasNextPage);
        self::assertSame(['one'], self::reasons($third->actions));
        self::assertFalse($third->hasNextPage);
        self::assertSame(5, $third->total, 'the total is of the whole log, not of the page');
        self::assertSame(['one'], self::reasons($history->page(Maker::Owner, 5, $ids['two'])->actions));
        self::assertSame([], $history->page(Maker::Owner, 5, $ids['one'])->actions);
    }

    /** @param Closure(): array{MemoryStore, ActionHistory} $make */
    #[DataProvider('histories')]
    public function testAnActionThatIsNotInTheLogHasNoneBeforeIt(Closure $make): void
    {
        [$store, $history] = $make();
        $store->record(new Action($store->nextId(), Maker::Owner, 'one', null, self::at(), null), [
            self::memory($store),
        ]);

        $page = $history->page(Maker::Owner, 5, $store->nextId());

        self::assertSame([], $page->actions);
        self::assertFalse($page->hasNextPage);
        self::assertSame(1, $page->total);
    }

    /** @param Closure(): array{MemoryStore, ActionHistory} $make */
    #[DataProvider('histories')]
    public function testAnAgentGetsItsOwnActionsAndThoseThatTouchedNothingOfAnotherAgent(Closure $make): void
    {
        [$store, $history] = $make();
        $owners = new MemoryRef(Mind::Owner, $store->nextId());
        $theirs = new MemoryRef(Mind::ChatGpt, $store->nextId());
        $record = static fn (Maker $by, string $reason, RowChange $change): mixed => $store->record(
            new Action($store->nextId(), $by, $reason, null, self::at(), null),
            [$change],
        );
        $record(Maker::Owner, 'the owner\'s', RowChange::add(Table::Memories, TestRows::memory($owners->id)));
        $record(
            Maker::ChatGpt,
            'in another mind',
            RowChange::add(Table::Memories, TestRows::memory($theirs->id, Mind::ChatGpt)),
        );
        $link = TestRows::link($store->nextId(), $owners, $theirs);
        $record(Maker::Owner, 'a link to it', RowChange::add(Table::Links, $link));
        $record(Maker::Owner, 'what came from it', RowChange::add(Table::Memories, TestRows::memory(
            $store->nextId(),
            with: ['origin_mind' => 'chatgpt', 'origin_id' => $theirs->id->asString()],
        )));
        $record(Maker::ChatGpt, 'theirs on the owner\'s', RowChange::add(
            Table::Notes,
            TestRows::note($store->nextId(), $owners),
        ));
        $record(Maker::Claude, 'its own, that took a link along', RowChange::remove(Table::Links, $link));

        $claudes = $history->page(Maker::Claude, 10, null);
        self::assertSame(
            ['its own, that took a link along', 'theirs on the owner\'s', 'the owner\'s'],
            self::reasons($claudes->actions),
        );
        self::assertSame(3, $claudes->total);
        self::assertSame(6, $history->page(Maker::ChatGpt, 10, null)->total);
        self::assertSame(6, $history->page(Maker::Owner, 10, null)->total);
        self::assertSame(['theirs on the owner\'s'], self::reasons(
            $history->page(Maker::Claude, 1, $claudes->actions[0]->action->id)->actions,
        ));
    }

    /** @param Closure(): array{MemoryStore, ActionHistory} $make */
    #[DataProvider('histories')]
    public function testAnEmptyLogHasNoPage(Closure $make): void
    {
        [, $history] = $make();

        $page = $history->page(Maker::Owner, 5, null);

        self::assertSame([], $page->actions);
        self::assertFalse($page->hasNextPage);
        self::assertSame(0, $page->total);
    }

    /**
     * @param list<ActionSummary> $actions
     * @return list<string>
     */
    private static function reasons(array $actions): array
    {
        return array_map(static fn (ActionSummary $summary): string => $summary->action->reason, $actions);
    }

    private static function memory(MemoryStore $store): RowChange
    {
        return RowChange::add(Table::Memories, TestRows::memory($store->nextId()));
    }

    private static function at(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-20T14:00:00Z');
    }
}
