<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\ChangeLog\Action;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\Id;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Mind;
use App\Domain\Voting\Vote;
use App\Domain\Voting\VoteBook;
use App\Infrastructure\Memory\InMemoryMemoryStore;
use App\Infrastructure\Memory\InMemoryVoteBook;
use App\Infrastructure\Postgres\PostgresVoteBook;
use App\Tests\Support\TestDatabase;
use App\Tests\Support\TestRows;
use Closure;
use LogicException;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/**
 * Both vote books behave the same: the in-memory one the application tests use, and PostgreSQL
 * (migrations/011-votes.sql), which runs when `TEST_DATABASE_URL` is set (`make test` sets it).
 *
 * @phpstan-type Made array{MemoryStore, VoteBook}
 */
final class VoteBookTest extends TestCase
{
    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): Made}> */
    public static function books(): iterable
    {
        yield 'in memory' => [static function (): array {
            $store = new InMemoryMemoryStore();

            return [$store, new InMemoryVoteBook($store)];
        }];
        yield 'PostgreSQL' => [static function (): array {
            $pdo = self::$pdo = TestDatabase::migrated();

            return [TestDatabase::store($pdo), new PostgresVoteBook($pdo)];
        }];
    }

    protected function tearDown(): void
    {
        if (self::$pdo !== null) {
            TestDatabase::drop(self::$pdo);
            self::$pdo = null;
        }
    }

    /** @param Closure(): Made $make */
    #[DataProvider('books')]
    public function testVotesAreReadBackExactlyTheNewestFirst(Closure $make): void
    {
        [$store, $book] = $make();
        self::memories($store, 1, 2);
        $oldest = self::vote(1, Maker::Claude, true, '2026-12-01T10:00:00.123456Z', 'it "helped" / \\ 🍵');
        $down = self::vote(1, Maker::Owner, false, '2026-12-02T10:00:00Z');
        $starting = Vote::starting(self::ref(2), Maker::Claude, 5, 'főzés', self::at('2026-12-03T10:00:00Z'));
        self::assertInstanceOf(Vote::class, $starting);
        $opened = Vote::opened(self::ref(2), Maker::Claude, self::at('2026-12-04T10:00:00Z'));
        foreach ([$starting, $oldest, $opened, $down] as $vote) {
            $book->keep($vote);
        }

        self::assertEquals([$opened, $starting, $down, $oldest], $book->since(self::at('2026-12-01T10:00:00Z')));
        self::assertEquals([$opened, $starting, $down], $book->since(self::at('2026-12-02T10:00:00Z')));
        self::assertSame([], $book->since(self::at('2026-12-04T10:00:01Z')));
    }

    /** @param Closure(): Made $make */
    #[DataProvider('books')]
    public function testVotesOfTheSameMomentComeByMemoryVoterAndKind(Closure $make): void
    {
        [$store, $book] = $make();
        self::memories($store, 1, 2);
        $at = '2026-12-01T10:00:00Z';
        $opened = Vote::opened(self::ref(1), Maker::Claude, self::at($at));
        $claudes = self::vote(1, Maker::Claude, true, $at);
        $owners = self::vote(1, Maker::Owner, true, $at);
        $second = self::vote(2, Maker::Claude, true, $at);
        foreach ([$second, $owners, $claudes, $opened] as $vote) {
            $book->keep($vote);
        }

        self::assertEquals([$opened, $claudes, $owners, $second], $book->since(self::at($at)));
    }

    /** @param Closure(): Made $make */
    #[DataProvider('books')]
    public function testAVoteOfTheSameVoterKindAndDayIsReplaced(Closure $make): void
    {
        [$store, $book] = $make();
        self::memories($store, 1);
        $book->keep(self::vote(1, Maker::Claude, true, '2026-12-01T00:00:00Z', 'it helped'));
        $second = self::vote(1, Maker::Claude, false, '2026-12-01T23:59:59Z');
        $nextDay = self::vote(1, Maker::Claude, true, '2026-12-02T00:00:00Z');
        $owners = self::vote(1, Maker::Owner, true, '2026-12-01T12:00:00Z');
        $opened = Vote::opened(self::ref(1), Maker::Claude, self::at('2026-12-01T12:30:00Z'));
        foreach ([$second, $nextDay, $owners, $opened] as $vote) {
            $book->keep($vote);
        }

        self::assertEquals([$nextDay, $second, $opened, $owners], $book->since(self::at('2026-12-01T00:00:00Z')));
    }

    /** @param Closure(): Made $make */
    #[DataProvider('books')]
    public function testAMemoryWhoseMakingIsUndoneTakesItsVotesWithIt(Closure $make): void
    {
        [$store, $book] = $make();
        $made = self::memories($store, 1);
        $book->keep(self::vote(1, Maker::Claude, true, '2026-12-01T10:00:00Z'));

        self::assertNull($store->record(self::action(200), [$made->reversed()]));

        self::assertSame([], $book->since(self::at('2026-01-01T00:00:00Z')));
    }

    private static function vote(int $memory, Maker $by, bool $up, string $at, ?string $reason = null): Vote
    {
        $vote = Vote::cast(self::ref($memory), $by, $up, $reason, self::at($at));

        return $vote instanceof Vote ? $vote : throw new LogicException("{$vote->field} {$vote->problem}");
    }

    private static function memories(MemoryStore $store, int ...$ids): RowChange
    {
        $change = null;
        foreach ($ids as $n) {
            $memory = Memory::fromRow(TestRows::memory(self::id($n), Mind::Claude, []));
            self::assertInstanceOf(Memory::class, $memory);
            $change = RowChange::add(Table::Memories, $memory->toRow());
            self::assertNull($store->record(self::action(100 + $n), [$change]));
        }

        return $change ?? throw new LogicException('no memory made');
    }

    private static function action(int $n): Action
    {
        return new Action(self::id(1000 + $n), Maker::Claude, 'a test', null, self::at('2026-12-21T08:00:00Z'), null);
    }

    private static function at(string $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment);
    }

    private static function ref(int $n): MemoryRef
    {
        return new MemoryRef(Mind::Claude, self::id($n));
    }

    private static function id(int $n): Id
    {
        return TestRows::id(sprintf('00000000-0000-7000-9000-%012d', $n));
    }
}
