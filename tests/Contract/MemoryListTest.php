<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\ListMemories\ReadModel\ListedMemory;
use App\Application\ListMemories\ReadModel\ListFilters;
use App\Application\ListMemories\ReadModel\ListOrder;
use App\Application\ListMemories\ReadModel\MemoryList;
use App\Application\ListMemories\ReadModel\MemoryPage;
use App\Domain\ChangeLog\Action;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\Id;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Mind;
use App\Infrastructure\Memory\InMemoryMemoryList;
use App\Infrastructure\Memory\InMemoryMemoryStore;
use App\Infrastructure\Postgres\PostgresMemoryList;
use App\Tests\Support\TestDatabase;
use App\Tests\Support\TestRows;
use Closure;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/**
 * ListMemories' read model, in memory and in PostgreSQL, over rows its memory store recorded: a
 * mind's memories, the latest start or the highest score first, narrowed to a span, a page at a time.
 */
final class MemoryListTest extends TestCase
{
    /** Ids in this order: a higher letter is a higher id. */
    private const string ID = '00000000-0000-7000-8000-00000000000';

    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): array{MemoryStore, MemoryList}}> */
    public static function lists(): iterable
    {
        yield 'in memory' => [static function (): array {
            $store = new InMemoryMemoryStore();

            return [$store, new InMemoryMemoryList($store)];
        }];
        yield 'PostgreSQL' => [static function (): array {
            $pdo = self::$pdo = TestDatabase::migrated();

            return [TestDatabase::store($pdo), new PostgresMemoryList($pdo)];
        }];
    }

    protected function tearDown(): void
    {
        if (self::$pdo !== null) {
            TestDatabase::drop(self::$pdo);
            self::$pdo = null;
        }
    }

    /** @param Closure(): array{MemoryStore, MemoryList} $make */
    #[DataProvider('lists')]
    public function testTheLatestStartIsFirstThenTheLatestRecordedThenTheHigherIdAndNoTimeIsLast(Closure $make): void
    {
        [$store, $list] = $make();
        self::keep($store, [
            'a' => ['happened_from' => null, 'happened_to' => null, 'recorded_at' => self::moment('2026-12-21')],
            'b' => self::valid('2026-01-01', '2026-01-10'),
            'c' => self::valid('2026-01-05', '2026-01-06', '2026-12-02'),
            'd' => self::valid('2026-01-05', '2026-01-31', '2026-12-01'),
            'e' => self::valid('2026-01-05', '2026-01-31', '2026-12-01'),
            'f' => ['happened_from' => null, 'happened_to' => null, 'recorded_at' => self::moment('2026-12-22')],
        ]);

        $page = self::latest($list, self::all(), 10, null);

        self::assertSame(['c', 'e', 'd', 'b', 'f', 'a'], self::letters($page->memories));
        self::assertFalse($page->hasNextPage);
        self::assertSame(6, $page->total);
    }

    /** @param Closure(): array{MemoryStore, MemoryList} $make */
    #[DataProvider('lists')]
    public function testOnlyTheOwnersMemoriesOfTheKindNotDeletedAreListedWithWhatTheyHold(Closure $make): void
    {
        [$store, $list] = $make();
        self::keep($store, [
            'a' => ['kind' => 'note'],
            'b' => ['deleted_at' => self::moment('2026-12-21')],
            'c' => ['properties' => ['barcode' => '0012', 'barcode_format' => 'qr']],
            'd' => ['mind' => 'claude'],
        ]);

        $page = self::latest($list, self::all(), 10, null);

        self::assertSame(['c'], self::letters($page->memories));
        self::assertSame(1, $page->total);
        self::assertSame(['barcode' => '0012', 'barcode_format' => 'qr'], $page->memories[0]->memory->properties);
    }

    /** @param Closure(): array{MemoryStore, MemoryList} $make */
    #[DataProvider('lists')]
    public function testASpanKeepsTheMemoriesWhoseTimeMeetsItItsEndsIncluded(Closure $make): void
    {
        [$store, $list] = $make();
        self::keep($store, [
            'a' => ['happened_from' => null, 'happened_to' => null],
            'b' => self::valid('2026-01-01', '2026-01-10'),
            'c' => self::valid('2026-01-10', '2026-01-20'),
            'd' => self::valid('2026-01-21', '2026-01-31'),
        ]);
        $from = static fn (string $at): ListFilters => new ListFilters(
            Mind::Owner,
            Kind::Coupon,
            new DateTimeImmutable($at),
            null,
        );
        $to = static fn (string $at): ListFilters => new ListFilters(
            Mind::Owner,
            Kind::Coupon,
            null,
            new DateTimeImmutable($at),
        );

        self::assertSame(['d', 'c', 'b'], self::letters(self::latest($list, $from('2026-01-10Z'), 10, null)->memories));
        self::assertSame(
            ['d', 'c'],
            self::letters(self::latest($list, $from('2026-01-10T00:00:00.000001Z'), 10, null)->memories),
        );
        self::assertSame(['c', 'b'], self::letters(self::latest($list, $to('2026-01-10Z'), 10, null)->memories));
        self::assertSame(['b'], self::letters(self::latest($list, $to('2026-01-09T23:59:59Z'), 10, null)->memories));
        $both = new ListFilters(
            Mind::Owner,
            Kind::Coupon,
            new DateTimeImmutable('2026-01-15Z'),
            new DateTimeImmutable('2026-01-16Z'),
        );
        self::assertSame(['c'], self::letters(self::latest($list, $both, 10, null)->memories));
        self::assertSame(1, self::latest($list, $both, 10, null)->total);
    }

    /** @param Closure(): array{MemoryStore, MemoryList} $make */
    #[DataProvider('lists')]
    public function testAPageGoesOnAfterAMemoryAndSaysWhetherMoreFollow(Closure $make): void
    {
        [$store, $list] = $make();
        self::keep($store, [
            'a' => ['happened_from' => null, 'happened_to' => null],
            'b' => self::valid('2026-01-01', '2026-01-10'),
            'c' => [...self::valid('2026-01-05', '2026-01-10'), 'deleted_at' => self::moment('2026-12-21')],
            'd' => self::valid('2026-01-10', '2026-01-20'),
            'e' => self::valid('2026-01-21', '2026-01-31'),
        ]);

        $first = self::latest($list, self::all(), 2, null);
        self::assertSame(['e', 'd'], self::letters($first->memories));
        self::assertTrue($first->hasNextPage);
        $second = self::latest($list, self::all(), 2, self::id('d'));
        self::assertSame(['b', 'a'], self::letters($second->memories));
        self::assertFalse($second->hasNextPage);
        self::assertSame(4, $second->total, 'the total is of every page');
        self::assertSame(
            ['b', 'a'],
            self::letters(self::latest($list, self::all(), 2, self::id('c'))->memories),
        );
        self::assertSame([], self::latest($list, self::all(), 2, self::id('a'))->memories);
    }

    /** @param Closure(): array{MemoryStore, MemoryList} $make */
    #[DataProvider('lists')]
    public function testAnIdOfNoMemoryHasNoneAfterIt(Closure $make): void
    {
        [$store, $list] = $make();
        self::keep($store, ['a' => [], 'b' => ['mind' => 'claude']]);

        foreach (['b', 'f'] as $notTheOwners) {
            $page = self::latest($list, self::all(), 5, self::id($notTheOwners));

            self::assertSame([], $page->memories);
            self::assertFalse($page->hasNextPage);
            self::assertSame(1, $page->total);
        }
    }

    /** @param Closure(): array{MemoryStore, MemoryList} $make */
    #[DataProvider('lists')]
    public function testByScoreTheHighestIsFirstThenTheNewestWhoseTimeIsItsStartOrElseWhenItWasRecorded(
        Closure $make,
    ): void {
        [$store, $list] = $make();
        self::keep($store, [
            'a' => self::valid('2026-01-01', '2026-01-10'),
            'b' => ['happened_from' => null, 'happened_to' => null, 'recorded_at' => self::moment('2026-06-01')],
            'c' => self::valid('2026-07-01', '2026-07-02', '2026-12-01'),
            'd' => self::valid('2026-07-01', '2026-07-02', '2026-12-02'),
            'e' => self::valid('2026-07-01', '2026-07-02', '2026-12-02'),
            'f' => self::valid('2026-12-01', '2026-12-02'),
        ]);
        $scores = [self::ID . 'a' => 0.25, self::ID . 'b' => 1.5, self::ID . 'f' => -1.0];
        $page = static fn (int $first, ?Id $after): MemoryPage => $list->page(
            self::all(),
            ListOrder::Score,
            $scores,
            [Mind::Owner],
            max(1, $first),
            $after,
        );

        $all = $page(10, null);
        self::assertSame(['b', 'a', 'e', 'd', 'c', 'f'], self::letters($all->memories));
        self::assertSame(
            [1.5, 0.25, 0.0, 0.0, 0.0, -1.0],
            array_map(static fn (ListedMemory $listed): float => $listed->score, $all->memories),
        );
        self::assertSame(['a', 'e'], self::letters($page(2, self::id('b'))->memories));
        self::assertTrue($page(2, self::id('b'))->hasNextPage);
        self::assertSame(['d', 'c', 'f'], self::letters($page(3, self::id('e'))->memories));
        self::assertFalse($page(3, self::id('e'))->hasNextPage);
        self::assertSame([], $page(3, self::id('f'))->memories);
    }

    /** @param Closure(): array{MemoryStore, MemoryList} $make */
    #[DataProvider('lists')]
    public function testByScoreWithoutAnyVoteTheNewestIsFirst(Closure $make): void
    {
        [$store, $list] = $make();
        self::keep($store, [
            'a' => self::valid('2026-02-01', '2026-02-10'),
            'b' => self::valid('2026-01-01', '2026-01-10'),
        ]);

        $page = $list->page(self::all(), ListOrder::Score, [], [Mind::Owner], 10, null);

        self::assertSame(['a', 'b'], self::letters($page->memories));
    }

    /** @param Closure(): array{MemoryStore, MemoryList} $make */
    #[DataProvider('lists')]
    public function testAnyMindIsListedAndEveryKind(Closure $make): void
    {
        [$store, $list] = $make();
        self::keep($store, ['a' => ['mind' => 'claude', 'kind' => 'note'], 'b' => ['mind' => 'claude'], 'c' => []]);

        $page = self::latest($list, new ListFilters(Mind::Claude, null, null, null), 1, null);
        self::assertSame(['b'], self::letters($page->memories));
        self::assertSame(2, $page->total);
        $next = self::latest($list, new ListFilters(Mind::Claude, null, null, null), 1, self::id('b'));
        self::assertSame(['a'], self::letters($next->memories));
        $notes = self::latest($list, new ListFilters(Mind::Claude, Kind::Note, null, null), 5, null);
        self::assertSame(['a'], self::letters($notes->memories));
    }

    /** @param Closure(): array{MemoryStore, MemoryList} $make */
    #[DataProvider('lists')]
    public function testLinksAreCountedBothWaysToMemoriesNotDeletedInTheMindsReached(Closure $make): void
    {
        [$store, $list] = $make();
        self::keep($store, [
            'a' => [],
            'b' => [],
            'c' => ['deleted_at' => self::moment('2026-12-21')],
            'd' => ['mind' => 'claude'],
        ]);
        $ref = static fn (string $letter, Mind $mind = Mind::Owner): MemoryRef => new MemoryRef(
            $mind,
            self::id($letter),
        );
        self::record($store, [
            RowChange::add(Table::Links, TestRows::link($store->nextId(), $ref('a'), $ref('b'))),
            RowChange::add(Table::Links, TestRows::link($store->nextId(), $ref('b'), $ref('a'), ['type' => 'related'])),
            RowChange::add(Table::Links, TestRows::link($store->nextId(), $ref('a'), $ref('c'))),
            RowChange::add(Table::Links, TestRows::link($store->nextId(), $ref('d', Mind::Claude), $ref('a'))),
        ]);
        $links = static fn (Mind ...$reached): array => array_map(
            static fn (ListedMemory $listed): int => $listed->links,
            $list->page(
                self::all(),
                ListOrder::Latest,
                [],
                [Mind::Owner, ...array_values($reached)],
                5,
                null,
            )->memories,
        );

        self::assertSame([2, 2], $links());
        self::assertSame([2, 3], $links(Mind::Claude), 'b, then a with the link of Claude\'s memory');
    }

    /** @param non-empty-array<string, array<string, mixed>> $memories what each differs in, by its letter */
    private static function keep(MemoryStore $store, array $memories): void
    {
        $changes = [];
        foreach ($memories as $letter => $with) {
            $changes[] = RowChange::add(Table::Memories, TestRows::memory(
                self::id($letter),
                ($with['mind'] ?? '') === 'claude' ? Mind::Claude : Mind::Owner,
                ['kind' => 'coupon', 'properties' => [], ...$with],
            ));
        }
        self::record($store, $changes);
    }

    /** @param non-empty-list<RowChange> $changes */
    private static function record(MemoryStore $store, array $changes): void
    {
        $at = new DateTimeImmutable('2026-12-22T10:00:00Z');
        $store->record(new Action($store->nextId(), Maker::Owner, 'made them', null, $at, null), $changes);
    }

    private static function latest(MemoryList $list, ListFilters $filters, int $first, ?Id $after): MemoryPage
    {
        return $list->page($filters, ListOrder::Latest, [], [Mind::Owner], max(1, $first), $after);
    }

    /** @return array<string, string> */
    private static function valid(string $from, string $to, string $recorded = '2026-12-20'): array
    {
        return [
            'happened_from' => self::moment($from),
            'happened_to' => self::moment($to),
            'recorded_at' => self::moment($recorded),
        ];
    }

    private static function moment(string $day): string
    {
        return "{$day}T00:00:00.000000+00:00";
    }

    private static function id(string $letter): Id
    {
        return TestRows::id(self::ID . $letter);
    }

    private static function all(): ListFilters
    {
        return new ListFilters(Mind::Owner, Kind::Coupon, null, null);
    }

    /**
     * @param list<ListedMemory> $memories
     * @return list<string>
     */
    private static function letters(array $memories): array
    {
        return array_map(
            static fn (ListedMemory $listed): string => substr($listed->memory->ref->id->asString(), -1),
            $memories,
        );
    }
}
