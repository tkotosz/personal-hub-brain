<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\GetMemory\ReadModel\LinkedMemory;
use App\Application\GetMemory\ReadModel\MemoryView;
use App\Application\GetMemory\ReadModel\MemoryViews;
use App\Domain\ChangeLog\Action;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\Alias;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Mind;
use App\Domain\Memory\Note;
use App\Domain\Memory\Reference;
use App\Infrastructure\Memory\InMemoryMemoryStore;
use App\Infrastructure\Memory\InMemoryMemoryViews;
use App\Infrastructure\Postgres\PostgresMemoryStore;
use App\Infrastructure\Postgres\PostgresMemoryViews;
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
 * GetMemory's read model, in memory and in PostgreSQL, over rows its memory store recorded: a
 * memory with what it has in the same order, its links both ways with the memory at the other
 * end, and what happened in it. PostgreSQL runs when `TEST_DATABASE_URL` is set (`make test`
 * sets it), in a schema of its own (`TestDatabase`).
 */
final class MemoryViewsTest extends TestCase
{
    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): array{MemoryStore, MemoryViews}}> */
    public static function views(): iterable
    {
        yield 'in memory' => [static function (): array {
            $store = new InMemoryMemoryStore();

            return [$store, new InMemoryMemoryViews($store)];
        }];
        yield 'PostgreSQL' => [static function (): array {
            $pdo = self::$pdo = TestDatabase::migrated();
            $rows = new PostgresRows($pdo);

            return [TestDatabase::store($pdo, $rows), new PostgresMemoryViews($pdo, $rows)];
        }];
    }

    protected function tearDown(): void
    {
        if (self::$pdo !== null) {
            TestDatabase::drop(self::$pdo);
            self::$pdo = null;
        }
    }

    /** @param Closure(): array{MemoryStore, MemoryViews} $make */
    #[DataProvider('views')]
    public function testAMemoryIsReadWithWhatItHasInOrder(Closure $make): void
    {
        [$store, $views] = $make();
        [$bike, $garage, $chain, $place] = [self::ref($store), self::ref($store), self::ref($store), self::ref($store)];
        $note = static fn (string $text, string $at): RowChange => RowChange::add(
            Table::Notes,
            TestRows::note($store->nextId(), $bike, ['text' => $text, 'written_at' => $at]),
        );
        $reference = static fn (string $address): RowChange => RowChange::add(
            Table::References,
            TestRows::reference($store->nextId(), $bike, ['address' => $address]),
        );
        $alias = static fn (string $name): RowChange => RowChange::add(
            Table::Aliases,
            TestRows::alias($store->nextId(), $bike, ['alias' => $name]),
        );
        $link = static fn (MemoryRef $from, MemoryRef $to, string $at): RowChange => RowChange::add(
            Table::Links,
            TestRows::link($store->nextId(), $from, $to, ['made_at' => $at]),
        );
        self::assertNull($store->record(self::action($store), [
            RowChange::add(Table::Memories, TestRows::memory($place->id, with: [
                'kind' => 'place',
                'title' => 'Budapest',
                'deleted_at' => '2026-12-20T10:00:00.000000+00:00',
            ])),
            RowChange::add(Table::Memories, TestRows::memory($bike->id, with: [
                'title' => 'The bike',
                'happened_in_mind' => 'owner',
                'happened_in_id' => $place->id->asString(),
            ])),
            RowChange::add(
                Table::Memories,
                TestRows::memory($garage->id, with: ['kind' => 'place', 'title' => 'Garage']),
            ),
            RowChange::add(Table::Memories, TestRows::memory($chain->id, with: ['title' => 'Chain replaced'])),
            $note('later', '2026-12-20T12:00:00.000000+00:00'),
            $note('earlier', '2026-12-20T11:00:00.000000+00:00'),
            $reference('https://b.example'),
            $reference('hub://activities/1'),
            $alias('the Cube'),
            $alias('Attain'),
            $link($bike, $garage, '2026-12-20T14:00:00.000000+00:00'),
            $link($chain, $bike, '2026-12-20T13:00:00.000000+00:00'),
        ]));

        $view = $views->view($bike, Mind::cases());

        self::assertNotNull($view);
        self::assertSame('The bike', $view->memory->title);
        self::assertSame(['earlier', 'later'], array_map(static fn (Note $n): string => $n->text, $view->notes));
        self::assertSame(
            ['https://b.example', 'hub://activities/1'],
            array_map(static fn (Reference $r): string => $r->address, $view->references),
        );
        self::assertSame(['Attain', 'the Cube'], array_map(static fn (Alias $a): string => $a->name, $view->aliases));
        self::assertSame(
            [['Chain replaced', false], ['Garage', true]],
            array_map(static fn (LinkedMemory $l): array => [$l->otherTitle, $l->outgoing], $view->links),
        );
        self::assertNotNull($view->happenedIn);
        self::assertSame('Budapest', $view->happenedIn->title);
        self::assertTrue($view->happenedIn->isDeleted());
        self::assertNull($views->view(self::ref($store), Mind::cases()));
        self::assertNull(
            $views->view(new MemoryRef(Mind::Claude, $bike->id), Mind::cases()),
            'the other mind holds no such memory',
        );
    }

    /** @param Closure(): array{MemoryStore, MemoryViews} $make */
    #[DataProvider('views')]
    public function testWhatIsInAnotherMindThanThoseAskedForIsLeftOut(Closure $make): void
    {
        [$store, $views] = $make();
        [$place, $trip] = [self::ref($store), self::ref($store)];
        $theirs = new MemoryRef(Mind::Gemini, $store->nextId());
        $at = ['happened_in_mind' => 'gemini', 'happened_in_id' => $theirs->id->asString()];
        self::assertNull($store->record(self::action($store), [
            RowChange::add(Table::Memories, TestRows::memory($place->id)),
            RowChange::add(Table::Memories, TestRows::memory($theirs->id, Mind::Gemini, [
                'happened_in_mind' => 'owner',
                'happened_in_id' => $place->id->asString(),
            ])),
            RowChange::add(Table::Memories, TestRows::memory($trip->id, with: [
                ...$at,
                'origin_mind' => 'gemini',
                'origin_id' => $theirs->id->asString(),
                'recorded_in_mind' => 'gemini',
                'recorded_in_id' => $theirs->id->asString(),
            ])),
            RowChange::add(Table::Links, TestRows::link($store->nextId(), $trip, $theirs)),
            RowChange::add(Table::Links, TestRows::link($store->nextId(), $theirs, $trip)),
        ]));

        $view = $views->view($trip, [Mind::Owner, Mind::Claude]);
        self::assertNotNull($view);
        self::assertNull($view->happenedIn);
        self::assertSame(
            [null, null, null],
            [$view->memory->happenedIn, $view->memory->recordedIn, $view->memory->origin->memory],
        );
        self::assertSame('the owner said so', $view->memory->origin->text);
        self::assertSame([], $view->links);
        self::assertSame(0, $views->view($place, [Mind::Owner, Mind::Claude])?->happenedHereCount);
        self::assertSame([], $views->view($place, [Mind::Owner, Mind::Claude])->happenedHere);

        $whole = $views->view($trip, [Mind::Owner, Mind::Gemini]);
        self::assertNotNull($whole);
        self::assertEquals($theirs, $whole->happenedIn?->ref);
        self::assertEquals($theirs, $whole->memory->origin->memory);
        self::assertCount(2, $whole->links);
        self::assertSame(1, $views->view($place, [Mind::Owner, Mind::Gemini])?->happenedHereCount);
    }

    /** @param Closure(): array{MemoryStore, MemoryViews} $make */
    #[DataProvider('views')]
    public function testWhatHappenedInAMemoryIsReadWithItNewestFirstWithoutTheDeleted(Closure $make): void
    {
        [$store, $views] = $make();
        [$place, $summer2025, $summer2026, $noTime, $deleted, $elsewhere] = [
            self::ref($store), self::ref($store), self::ref($store), self::ref($store), self::ref($store),
            self::ref($store),
        ];
        $in = ['happened_in_mind' => 'owner', 'happened_in_id' => $place->id->asString()];
        $at = static fn (string $from): array => ['happened_from' => $from, 'happened_to' => $from];
        self::assertNull($store->record(self::action($store), [
            RowChange::add(Table::Memories, TestRows::memory($place->id)),
            RowChange::add(Table::Memories, TestRows::memory(
                $summer2025->id,
                with: [...$in, ...$at('2025-07-01T08:00:00.000000+00:00')],
            )),
            RowChange::add(Table::Memories, TestRows::memory(
                $summer2026->id,
                with: [...$in, ...$at('2026-07-20T08:00:00.000000+00:00')],
            )),
            RowChange::add(Table::Memories, TestRows::memory(
                $noTime->id,
                with: [...$in, 'happened_from' => null, 'happened_to' => null],
            )),
            RowChange::add(Table::Memories, TestRows::memory($deleted->id, with: [
                ...$in,
                ...$at('2027-01-01T08:00:00.000000+00:00'),
                'deleted_at' => '2026-12-20T10:00:00.000000+00:00',
            ])),
            RowChange::add(Table::Memories, TestRows::memory($elsewhere->id)),
        ]));

        $view = $views->view($place, Mind::cases());

        self::assertNotNull($view);
        self::assertSame(3, $view->happenedHereCount);
        self::assertEquals(
            [$summer2026, $summer2025, $noTime],
            array_map(static fn (Memory $here): MemoryRef => $here->ref, $view->happenedHere),
        );
        $nothingHere = $views->view($elsewhere, Mind::cases());
        self::assertNotNull($nothingHere);
        self::assertSame(0, $nothingHere->happenedHereCount);
        self::assertSame([], $nothingHere->happenedHere);
    }

    /** @param Closure(): array{MemoryStore, MemoryViews} $make */
    #[DataProvider('views')]
    public function testOfWhatHappenedInAMemoryTheLatestTwentyAreReadAndAllCounted(Closure $make): void
    {
        [$store, $views] = $make();
        $place = self::ref($store);
        $in = ['happened_in_mind' => 'owner', 'happened_in_id' => $place->id->asString()];
        $added = [];
        $rows = [RowChange::add(Table::Memories, TestRows::memory($place->id))];
        foreach (range(1, MemoryView::HAPPENED_HERE + 1) as $day) {
            $added[] = $ref = self::ref($store);
            $at = sprintf('2026-01-%02dT08:00:00.000000+00:00', $day);
            $rows[] = RowChange::add(Table::Memories, TestRows::memory(
                $ref->id,
                with: [...$in, 'happened_from' => $at, 'happened_to' => $at],
            ));
        }
        self::assertNull($store->record(self::action($store), $rows));

        $view = $views->view($place, Mind::cases());

        self::assertNotNull($view);
        self::assertSame(MemoryView::HAPPENED_HERE + 1, $view->happenedHereCount);
        self::assertEquals(
            array_slice(array_reverse($added), 0, MemoryView::HAPPENED_HERE),
            array_map(static fn (Memory $here): MemoryRef => $here->ref, $view->happenedHere),
        );
    }

    private static function ref(MemoryStore $store): MemoryRef
    {
        return new MemoryRef(Mind::Owner, $store->nextId());
    }

    private static function action(MemoryStore $store): Action
    {
        return new Action(
            $store->nextId(),
            Maker::Claude,
            'a test action',
            'a test',
            new DateTimeImmutable('2026-12-20T14:00:00Z'),
            null,
        );
    }
}
