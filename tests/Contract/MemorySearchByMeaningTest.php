<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\SearchMemories\ReadModel\MemorySearch;
use App\Application\SearchMemories\ReadModel\QuestionMeaning;
use App\Application\SearchMemories\ReadModel\SearchBranch;
use App\Application\SearchMemories\ReadModel\SearchFilters;
use App\Application\SearchMemories\ReadModel\SearchHit;
use App\Domain\ChangeLog\Action;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\Table;
use App\Domain\Meaning\Embedding;
use App\Domain\Meaning\MemoryVectors;
use App\Domain\Meaning\Vector;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Mind;
use App\Infrastructure\Memory\InMemoryMemorySearch;
use App\Infrastructure\Memory\InMemoryMemoryStore;
use App\Infrastructure\Memory\InMemoryMemoryVectors;
use App\Infrastructure\Postgres\PostgresMemorySearch;
use App\Infrastructure\Postgres\PostgresMemoryVectors;
use App\Tests\Support\TestDatabase;
use App\Tests\Support\TestRows;
use App\Tests\Support\TestVectors;
use Closure;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/**
 * Search by meaning, in memory and in PostgreSQL: the memories whose vectors are near the question's
 * (within the distance, of the question's model version, never a deleted one) are found without
 * sharing a word with it, nearest first, narrowed by the same filters as words, fused with the words'
 * list: one found both ways comes first. PostgreSQL runs when `TEST_DATABASE_URL` is set.
 */
final class MemorySearchByMeaningTest extends TestCase
{
    private const string MODEL = 'test-model';

    /** The farthest a memory may be: a lean of 0.5 is about 0.106 from its axis, a lean of 1 about 0.293. */
    private const float WITHIN = 0.15;

    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): array{MemoryStore, MemorySearch, MemoryVectors}}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static function (): array {
            $store = new InMemoryMemoryStore();

            return [$store, new InMemoryMemorySearch($store), new InMemoryMemoryVectors($store)];
        }];
        yield 'PostgreSQL' => [static function (): array {
            $pdo = self::$pdo = TestDatabase::migrated();

            return [TestDatabase::store($pdo), new PostgresMemorySearch($pdo), new PostgresMemoryVectors($pdo)];
        }];
    }

    protected function tearDown(): void
    {
        if (self::$pdo !== null) {
            TestDatabase::drop(self::$pdo);
            self::$pdo = null;
        }
    }

    /** @param Closure(): array{MemoryStore, MemorySearch, MemoryVectors} $make */
    #[DataProvider('stores')]
    public function testTheMemoriesNearTheQuestionAreFoundNearestFirstAndTheFarOnesAreNot(Closure $make): void
    {
        [$store, $search, $vectors] = $make();
        $near = self::add($store, 'Esti kör');
        $nearer = self::add($store, 'Reggeli kör');
        $far = self::add($store, 'Vízóra');
        $unrelated = self::add($store, 'Kerékpárszerviz');
        self::embed($vectors, [
            $near->asString() => TestVectors::between(1, 2, 0.5),
            $nearer->asString() => TestVectors::along(1),
            $far->asString() => TestVectors::between(1, 3, 1.0),
            $unrelated->asString() => TestVectors::along(4),
        ]);

        $hits = $search->search(self::filters(self::asking(TestVectors::along(1))));

        self::assertSame([$nearer->asString(), $near->asString()], self::refs($hits->hits));
        self::assertSame(2, $hits->total);
        self::assertSame([SearchBranch::Meaning], $hits->hits[0]->foundBy);
        self::assertSame('Reggeli kör', $hits->hits[0]->title);
    }

    /** @param Closure(): array{MemoryStore, MemorySearch, MemoryVectors} $make */
    #[DataProvider('stores')]
    public function testAMemoryFoundByWordsAndByMeaningComesBeforeOneFoundByEither(Closure $make): void
    {
        [$store, $search, $vectors] = $make();
        $byMeaning = self::add($store, 'Esti kör');
        $both = self::add($store, 'Bike ride');
        self::embed($vectors, [
            $byMeaning->asString() => TestVectors::along(1),
            $both->asString() => TestVectors::between(1, 2, 0.5),
        ]);

        $hits = $search->search(self::filters(self::asking(TestVectors::along(1)), 'bike ride'));

        self::assertSame([$both->asString(), $byMeaning->asString()], self::refs($hits->hits));
        self::assertContains(SearchBranch::Spelling, $hits->hits[0]->foundBy);
        self::assertContains(SearchBranch::Meaning, $hits->hits[0]->foundBy);
        self::assertSame([SearchBranch::Meaning], $hits->hits[1]->foundBy);
        self::assertSame(2, $hits->total);
    }

    /** @param Closure(): array{MemoryStore, MemorySearch, MemoryVectors} $make */
    #[DataProvider('stores')]
    public function testADeletedMemoryIsNotFoundByMeaningEvenWhenDeletedOnesAreAsked(Closure $make): void
    {
        [$store, $search, $vectors] = $make();
        $deleted = self::add($store, 'Esti kör', deleted: true);
        $kept = self::add($store, 'Reggeli kör');
        self::embed($vectors, [
            $deleted->asString() => TestVectors::along(1),
            $kept->asString() => TestVectors::along(1),
        ]);

        $hits = $search->search(self::filters(self::asking(TestVectors::along(1)), deleted: true));

        self::assertSame([$kept->asString()], self::refs($hits->hits));
    }

    /** @param Closure(): array{MemoryStore, MemorySearch, MemoryVectors} $make */
    #[DataProvider('stores')]
    public function testVectorsOfAnotherModelVersionAreNeverCompared(Closure $make): void
    {
        [$store, $search, $vectors] = $make();
        $old = self::add($store, 'Esti kör');
        $current = self::add($store, 'Reggeli kör');
        self::embed($vectors, [$old->asString() => TestVectors::along(1)], 'an-older-model');
        self::embed($vectors, [$current->asString() => TestVectors::along(1)]);

        $hits = $search->search(self::filters(self::asking(TestVectors::along(1))));

        self::assertSame([$current->asString()], self::refs($hits->hits));
    }

    /** @param Closure(): array{MemoryStore, MemorySearch, MemoryVectors} $make */
    #[DataProvider('stores')]
    public function testTheFiltersNarrowTheMeaningToo(Closure $make): void
    {
        [$store, $search, $vectors] = $make();
        $topic = self::add($store, 'Esti kör', kind: 'topic');
        $note = self::add($store, 'Reggeli kör');
        $claudes = self::add($store, 'Claude köre', mind: Mind::Claude);
        $along = TestVectors::along(1);
        self::embed($vectors, [
            $topic->asString() => $along,
            $note->asString() => $along,
            $claudes->asString() => $along,
        ]);
        $asking = self::asking($along);

        $topics = $search->search(self::filters($asking, kind: Kind::Topic));
        $claude = $search->search(self::filters($asking, minds: [Mind::Claude]));
        self::assertSame([$topic->asString()], self::refs($topics->hits));
        self::assertSame([$claudes->asString()], self::refs($claude->hits));
        self::assertCount(2, $search->search(self::filters($asking))->hits);
        self::assertCount(3, $search->search(self::filters($asking, minds: [Mind::Owner, Mind::Claude]))->hits);
        self::assertCount(1, $search->search(self::filters($asking, most: 1))->hits);
        self::assertSame(2, $search->search(self::filters($asking, most: 1))->total);
    }

    /** @param Closure(): array{MemoryStore, MemorySearch, MemoryVectors} $make */
    #[DataProvider('stores')]
    public function testWithoutTheQuestionsMeaningOnlyWordsFind(Closure $make): void
    {
        [$store, $search, $vectors] = $make();
        $memory = self::add($store, 'Esti kör');
        self::embed($vectors, [$memory->asString() => TestVectors::along(1)]);

        self::assertSame([], $search->search(self::filters(null))->hits);
        $hits = $search->search(self::filters(null, 'kör'))->hits;
        self::assertSame([$memory->asString()], self::refs($hits));
        self::assertNotContains(SearchBranch::Meaning, $hits[0]->foundBy);
    }

    /**
     * @param array<string, Vector> $byMemory
     */
    private static function embed(MemoryVectors $vectors, array $byMemory, string $model = self::MODEL): void
    {
        foreach ($vectors->stale(100) as $stale) {
            $vector = $byMemory[$stale->memory->asString()] ?? null;
            if ($vector !== null) {
                $vectors->keep($stale, 'hash', new Embedding($model, $vector));
            }
        }
    }

    private static function asking(Vector $question): QuestionMeaning
    {
        return new QuestionMeaning(new Embedding(self::MODEL, $question), self::WITHIN);
    }

    private static function add(
        MemoryStore $store,
        string $title,
        string $kind = 'note',
        Mind $mind = Mind::Owner,
        bool $deleted = false,
    ): MemoryRef {
        $memory = new MemoryRef($mind, $store->nextId());
        $row = TestRows::memory($memory->id, $mind, [
            'kind' => $kind,
            'title' => $title,
            'evidence' => null,
            'happened_from' => null,
            'happened_to' => null,
            'happened_shape' => null,
            'properties' => [],
            'deleted_at' => $deleted ? '2026-12-20T12:00:00.000000+00:00' : null,
        ]);
        $action = new Action($store->nextId(), Maker::Owner, 'a meaning test', null, new DateTimeImmutable(), null);
        self::assertNull($store->record($action, [RowChange::add(Table::Memories, $row)]));

        return $memory;
    }

    /**
     * The words are ones no memory has unless a test gives them: only the meaning finds.
     *
     * @param list<Mind> $minds
     * @param int<1, max> $most
     */
    private static function filters(
        ?QuestionMeaning $meaning,
        string $words = 'zqnothing',
        array $minds = [Mind::Owner],
        ?Kind $kind = null,
        bool $deleted = false,
        int $most = 20,
    ): SearchFilters {
        $minds = $minds === [] ? [Mind::Owner] : $minds;

        return new SearchFilters($words, $minds, $kind, null, null, $deleted, $most, $meaning);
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
