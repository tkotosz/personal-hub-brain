<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\ChangeLog\Action;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\Table;
use App\Domain\Guidance\Guidance;
use App\Domain\Guidance\GuidanceBook;
use App\Domain\Memory\Id;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Mind;
use App\Infrastructure\Memory\InMemoryGuidanceBook;
use App\Infrastructure\Memory\InMemoryMemoryStore;
use App\Infrastructure\Postgres\PostgresGuidanceBook;
use App\Tests\Support\TestDatabase;
use App\Tests\Support\TestRows;
use Closure;
use LogicException;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/**
 * Both guidance books behave the same: the in-memory one the application tests use, and PostgreSQL
 * (migrations/009-guidance.sql), which runs when `TEST_DATABASE_URL` is set (`make test` sets it).
 *
 * @phpstan-type Made array{MemoryStore, GuidanceBook}
 */
final class GuidanceBookTest extends TestCase
{
    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): Made}> */
    public static function books(): iterable
    {
        yield 'in memory' => [static function (): array {
            $store = new InMemoryMemoryStore();

            return [$store, new InMemoryGuidanceBook($store)];
        }];
        yield 'PostgreSQL' => [static function (): array {
            $pdo = self::$pdo = TestDatabase::migrated();

            return [TestDatabase::store($pdo), new PostgresGuidanceBook($pdo)];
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
    public function testItIsReadBackExactlyAsItWasKeptTheFirstAskedForFirst(Closure $make): void
    {
        [$store, $book] = $make();
        self::memories($store, 1, 2, 3);
        $later = self::guidance(1, 'skill', '2026-12-20T09:00:00.123456+00:00', [
            'name' => 'főzés',
            'applies_when' => 'making "tea"',
            'why' => null,
            'text' => "Warm the pot.\n\nThen: ä / \\ 🍵",
        ]);
        $secondOfTwo = self::guidance(3, 'core', '2026-12-20T08:00:00+00:00', null);
        $firstOfTwo = self::guidance(2, 'core', '2026-12-20T08:00:00+00:00', null);
        $book->keep($later);
        $book->keep($secondOfTwo);
        $book->keep($firstOfTwo);

        self::assertEquals([$firstOfTwo, $secondOfTwo, $later], $book->all());
        self::assertEquals($later, $book->of($later->memory));
        self::assertSame($later->approved?->digest(), $book->of($later->memory)?->approved?->digest());
        self::assertNull($book->of(new MemoryRef(Mind::Owner, self::id(1))));
        self::assertNull($book->of(new MemoryRef(Mind::Claude, self::id(9))));
    }

    /** @param Closure(): Made $make */
    #[DataProvider('books')]
    public function testKeepingItAgainReplacesItAndRemovingItTakesItOut(Closure $make): void
    {
        [$store, $book] = $make();
        self::memories($store, 1, 2);
        $waiting = self::guidance(1, 'core', '2026-12-20T08:00:00+00:00', null);
        $other = self::guidance(2, 'core', '2026-12-20T09:00:00+00:00', null);
        $approved = self::guidance(1, 'core', '2026-12-20T08:00:00+00:00', ['name' => 'Tea']);
        $book->keep($waiting);
        $book->keep($other);
        $book->keep($approved);
        self::assertEquals([$approved, $other], $book->all());

        $book->remove($approved->memory);
        $book->remove($approved->memory);

        self::assertEquals([$other], $book->all());
        self::assertNull($book->of($approved->memory));
    }

    /** @param Closure(): Made $make */
    #[DataProvider('books')]
    public function testAMemoryWhoseMakingIsUndoneTakesItsGuidanceWithIt(Closure $make): void
    {
        [$store, $book] = $make();
        $made = self::memories($store, 1);
        $guidance = self::guidance(1, 'core', '2026-12-20T08:00:00+00:00', ['name' => 'Tea']);
        $book->keep($guidance);

        self::assertNull($store->record(self::action(200), [$made->reversed()]));

        self::assertSame([], $book->all());
        self::assertNull($book->of($guidance->memory));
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

    /** @param array<string, string|null>|null $approved */
    private static function guidance(int $n, string $role, string $at, ?array $approved): Guidance
    {
        $guidance = Guidance::fromRow([
            'mind' => 'claude',
            'memory_id' => self::id($n)->asString(),
            'role' => $role,
            'asked_by' => 'claude',
            'asked_at' => $at,
            'approved' => $approved,
            'approved_at' => $approved === null ? null : '2026-12-21T08:00:00.5+00:00',
        ]);

        return $guidance instanceof InvalidValue
            ? throw new LogicException("{$guidance->field} {$guidance->problem}")
            : $guidance;
    }

    private static function action(int $n): Action
    {
        $at = new DateTimeImmutable('2026-12-21T08:00:00+00:00');

        return new Action(self::id(1000 + $n), Maker::Claude, 'a test', null, $at, null);
    }

    private static function id(int $n): Id
    {
        $id = Id::from(sprintf('00000000-0000-7000-9000-%012d', $n));

        return $id instanceof Id ? $id : throw new LogicException('no id');
    }
}
