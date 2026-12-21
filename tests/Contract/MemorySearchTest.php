<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\SearchMemories\ReadModel\MemorySearch;
use App\Application\SearchMemories\ReadModel\SearchFilters;
use App\Application\SearchMemories\ReadModel\SearchHit;
use App\Domain\ChangeLog\Action;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Mind;
use App\Infrastructure\Memory\InMemoryMemorySearch;
use App\Infrastructure\Memory\InMemoryMemoryStore;
use App\Infrastructure\Postgres\PostgresMemorySearch;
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
 * SearchMemories' read model, in memory and in PostgreSQL, over memories its store recorded: found
 * by every word, without accents and inside longer words, titles before aliases before notes and
 * evidence, narrowed by mind, kind, deletion and time, at most as many as asked with how many in
 * all. What only PostgreSQL does (word forms, a near spelling) is tested in
 * `PostgresMemorySearchTest`. PostgreSQL runs when `TEST_DATABASE_URL` is set (`make test` sets
 * it), in a schema of its own (`TestDatabase`).
 */
final class MemorySearchTest extends TestCase
{
    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): array{MemoryStore, MemorySearch}}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static function (): array {
            $store = new InMemoryMemoryStore();

            return [$store, new InMemoryMemorySearch($store)];
        }];
        yield 'PostgreSQL' => [static function (): array {
            $pdo = self::$pdo = TestDatabase::migrated();

            return [
                new PostgresMemoryStore($pdo, new PostgresRows($pdo), new SystemClock()),
                new PostgresMemorySearch($pdo),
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

    /** @param Closure(): array{MemoryStore, MemorySearch} $make */
    #[DataProvider('stores')]
    public function testATitleAnAliasOrANoteFindsTheMemoryTitlesFirst(Closure $make): void
    {
        [$store, $search] = $make();
        $note = self::add($store, 'Weekend', notes: ['rode the Balaton loop again']);
        $alias = self::add($store, 'Afternoon ride', aliases: ['the Balaton loop']);
        $title = self::add($store, 'Balaton loop');

        $hits = $search->search(self::filters('balaton loop'));

        self::assertSame([$title, $alias, $note], self::refs($hits->hits));
        self::assertSame(3, $hits->total);
        self::assertSame(['the Balaton loop'], $hits->hits[1]->aliases);
        self::assertSame('rode the Balaton loop again', $hits->hits[2]->notes);
    }

    /** @param Closure(): array{MemoryStore, MemorySearch} $make */
    #[DataProvider('stores')]
    public function testItsEvidenceFindsAMemoryAfterItsNotes(Closure $make): void
    {
        [$store, $search] = $make();
        $mail = self::add($store, 'Értesítés', evidence: 'A vízmérő cseréje jövő héten lesz.');
        $note = self::add($store, 'Vízóra', notes: ['vízmérő cseréje']);
        $without = self::add($store, 'Vízmérő cseréje nélkül', evidence: null);

        $hits = $search->search(self::filters('vízmérő cseréje'));

        self::assertSame([$without, $note, $mail], self::refs($hits->hits));
        self::assertSame('A vízmérő cseréje jövő héten lesz.', $hits->hits[2]->evidence);
        self::assertSame('', $hits->hits[0]->evidence);
    }

    /** @param Closure(): array{MemoryStore, MemorySearch} $make */
    #[DataProvider('stores')]
    public function testAccentsAndLongerWordsDontHideAMemoryButEveryWordMustBeThere(Closure $make): void
    {
        [$store, $search] = $make();
        $meter = self::add($store, 'Vízóra leolvasás');
        $service = self::add($store, 'Kerékpárszerviz');

        self::assertSame([$meter], self::refs($search->search(self::filters('vizora'))->hits));
        self::assertSame([$service], self::refs($search->search(self::filters('szerviz'))->hits));
        $none = $search->search(self::filters('vízóra szerviz'));
        self::assertSame([], self::refs($none->hits));
        self::assertSame(0, $none->total);
    }

    /** @param Closure(): array{MemoryStore, MemorySearch} $make */
    #[DataProvider('stores')]
    public function testTheFiltersNarrowTheSearch(Closure $make): void
    {
        [$store, $search] = $make();
        $march = self::add($store, 'Vízóra', kind: 'topic', happened: '2026-03-01T10:00:00Z');
        $april = self::add($store, 'Vízóra tavasszal', happened: '2026-04-01T10:00:00Z');
        $claudes = self::add($store, 'Vízóra Claude', mind: Mind::Claude);
        $deleted = self::add($store, 'Vízóra törölve', deleted: true);
        $undated = self::add($store, 'Vízóra valamikor');

        self::assertEqualsCanonicalizing(
            [$march, $april, $undated],
            self::refs($search->search(self::filters('vízóra'))->hits),
        );
        self::assertSame([$claudes], self::refs($search->search(self::filters('vízóra', [Mind::Claude]))->hits));
        self::assertCount(4, $search->search(self::filters('vízóra', [Mind::Owner, Mind::Claude]))->hits);
        self::assertSame([$march], self::refs($search->search(self::filters('vízóra', kind: Kind::Topic))->hits));
        self::assertSame([$april], self::refs($search->search(self::filters(
            'vízóra',
            from: new DateTimeImmutable('2026-03-15T00:00:00Z'),
            to: new DateTimeImmutable('2026-04-30T00:00:00Z'),
        ))->hits));
        $withDeleted = $search->search(self::filters('vízóra', deleted: true))->hits;
        self::assertContains($deleted, self::refs($withDeleted));
        self::assertCount(4, $withDeleted);
        foreach ($withDeleted as $hit) {
            self::assertSame($hit->memory->asString() === $deleted, $hit->deleted);
        }
        self::assertSame([$march], self::refs($search->search(self::filters(
            'vízóra',
            from: new DateTimeImmutable('2026-03-01T10:00:00Z'),
            to: new DateTimeImmutable('2026-03-01T10:00:00Z'),
        ))->hits));
        $one = $search->search(self::filters('vízóra', most: 1));
        self::assertCount(1, $one->hits);
        self::assertSame(3, $one->total);
    }

    /** @param Closure(): array{MemoryStore, MemorySearch} $make */
    #[DataProvider('stores')]
    public function testAHitHasWhenItHappened(Closure $make): void
    {
        [$store, $search] = $make();
        self::add($store, 'Vízóra', happened: '2026-03-01T10:00:00Z');
        self::add($store, 'Vízóra valamikor');

        $hits = $search->search(self::filters('vízóra'))->hits;

        self::assertEquals(new DateTimeImmutable('2026-03-01T10:00:00Z'), $hits[0]->happenedFrom);
        self::assertEquals(new DateTimeImmutable('2026-03-01T10:00:00Z'), $hits[0]->happenedTo);
        self::assertNull($hits[1]->happenedFrom);
        self::assertNull($hits[1]->happenedTo);
        self::assertSame(Kind::Note, $hits[0]->kind);
    }

    /** @param Closure(): array{MemoryStore, MemorySearch} $make */
    #[DataProvider('stores')]
    public function testMemoriesFoundAlikeComeLatestFirst(Closure $make): void
    {
        [$store, $search] = $make();
        $old = self::add($store, 'Balatonfűzfő', happened: '2026-03-30T08:00:00Z');
        $new = self::add($store, 'Balatonfűzfő', happened: '2026-04-14T08:00:00Z');
        $middle = self::add($store, 'Balatonfűzfő', happened: '2026-04-09T08:00:00Z');

        $hits = $search->search(self::filters('balatonfuzfo'))->hits;

        self::assertSame([$new, $middle, $old], self::refs($hits));
    }

    /**
     * @param list<string> $aliases
     * @param list<string> $notes
     */
    private static function add(
        MemoryStore $store,
        string $title,
        string $kind = 'note',
        ?string $happened = null,
        array $aliases = [],
        array $notes = [],
        Mind $mind = Mind::Owner,
        bool $deleted = false,
        ?string $evidence = null,
    ): string {
        $memory = new MemoryRef($mind, $store->nextId());
        $moment = $happened === null ? null : new DateTimeImmutable($happened)->format('Y-m-d\TH:i:s.uP');
        $changes = [RowChange::add(Table::Memories, TestRows::memory($memory->id, $mind, [
            'kind' => $kind,
            'title' => $title,
            'evidence' => $evidence,
            'happened_from' => $moment,
            'happened_to' => $moment,
            'happened_shape' => null,
            'properties' => [],
            'deleted_at' => $deleted ? '2026-12-20T12:00:00.000000+00:00' : null,
        ]))];
        foreach ($aliases as $alias) {
            $row = TestRows::alias($store->nextId(), $memory, ['alias' => $alias]);
            $changes[] = RowChange::add(Table::Aliases, $row);
        }
        foreach ($notes as $note) {
            $changes[] = RowChange::add(Table::Notes, TestRows::note($store->nextId(), $memory, ['text' => $note]));
        }
        $action = new Action($store->nextId(), Maker::Owner, 'a search test', null, new DateTimeImmutable(), null);
        self::assertNull($store->record($action, $changes));

        return $memory->asString();
    }

    /**
     * @param list<Mind> $minds
     * @param int<1, max> $most
     */
    private static function filters(
        string $words,
        array $minds = [Mind::Owner],
        ?Kind $kind = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        bool $deleted = false,
        int $most = 20,
    ): SearchFilters {
        return new SearchFilters($words, $minds === [] ? [Mind::Owner] : $minds, $kind, $from, $to, $deleted, $most);
    }

    /**
     * @param list<SearchHit> $hits
     * @return list<string>
     */
    private static function refs(array $hits): array
    {
        return array_map(static fn (SearchHit $hit): string => $hit->memory->asString(), $hits);
    }
}
