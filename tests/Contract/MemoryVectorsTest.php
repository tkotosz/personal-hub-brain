<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\ChangeLog\Action;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\Table;
use App\Domain\Meaning\Embedding;
use App\Domain\Meaning\MeaningText;
use App\Domain\Meaning\MemoryVectors;
use App\Domain\Meaning\StaleMemory;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Mind;
use App\Infrastructure\Memory\InMemoryMemoryStore;
use App\Infrastructure\Memory\InMemoryMemoryVectors;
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
 * The memories' vectors, in memory and in PostgreSQL, over memories their store recorded: every
 * change to a memory, its notes or its aliases makes its vector stale (the latest changed first),
 * a vector is kept, confirmed or removed only while the change `stale()` gave is still the latest,
 * and marking everything stale forgets the text hashes. PostgreSQL runs when `TEST_DATABASE_URL` is
 * set (`make test` sets it), in a schema of its own (`TestDatabase`).
 */
final class MemoryVectorsTest extends TestCase
{
    private const string MODEL = 'test-model';

    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): array{MemoryStore, MemoryVectors}}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static function (): array {
            $store = new InMemoryMemoryStore();

            return [$store, new InMemoryMemoryVectors($store)];
        }];
        yield 'PostgreSQL' => [static function (): array {
            $pdo = self::$pdo = TestDatabase::migrated();

            return [TestDatabase::store($pdo), new PostgresMemoryVectors($pdo)];
        }];
    }

    protected function tearDown(): void
    {
        if (self::$pdo !== null) {
            TestDatabase::drop(self::$pdo);
            self::$pdo = null;
        }
    }

    /** @param Closure(): array{MemoryStore, MemoryVectors} $make */
    #[DataProvider('stores')]
    public function testANewMemoryIsStaleWithWhatItsVectorIsMadeOf(Closure $make): void
    {
        [$store, $vectors] = $make();
        $memory = self::add($store, 'Esti kör', aliases: ['the evening loop', 'Az esti kör'], notes: ['Windy.']);

        $stale = $vectors->stale(10);

        self::assertCount(1, $stale);
        self::assertSame($memory->asString(), $stale[0]->memory->asString());
        self::assertSame(Kind::Note, $stale[0]->kind);
        self::assertSame('Esti kör', $stale[0]->title);
        self::assertSame(['Az esti kör', 'the evening loop'], $stale[0]->aliases);
        self::assertSame('Windy.', $stale[0]->notes);
        self::assertSame('seen at dusk', $stale[0]->evidence);
        self::assertSame(['sport' => 'road_biking'], $stale[0]->properties);
        self::assertNull($stale[0]->keptHash);
        self::assertNull($stale[0]->keptModel);
    }

    /** @param Closure(): array{MemoryStore, MemoryVectors} $make */
    #[DataProvider('stores')]
    public function testAVectorKeptIsNotStaleAnyMoreAndRemembersItsHashAndModel(Closure $make): void
    {
        [$store, $vectors] = $make();
        self::add($store, 'Esti kör');
        $stale = $vectors->stale(10)[0];

        $vectors->keep($stale, MeaningText::hash('Esti kör'), new Embedding(self::MODEL, TestVectors::along(1)));

        self::assertSame([], $vectors->stale(10));
    }

    /** @param Closure(): array{MemoryStore, MemoryVectors} $make */
    #[DataProvider('stores')]
    public function testAChangeMakesItStaleAgainAndItKeepsWhatItWasMadeFrom(Closure $make): void
    {
        [$store, $vectors] = $make();
        $memory = self::add($store, 'Esti kör');
        $vectors->keep($vectors->stale(10)[0], 'the hash', new Embedding(self::MODEL, TestVectors::along(1)));

        self::addNote($store, $memory, 'Windy.');
        $stale = $vectors->stale(10);

        self::assertCount(1, $stale);
        self::assertSame('the hash', $stale[0]->keptHash);
        self::assertSame(self::MODEL, $stale[0]->keptModel);
        self::assertSame('Windy.', $stale[0]->notes);
    }

    /** @param Closure(): array{MemoryStore, MemoryVectors} $make */
    #[DataProvider('stores')]
    public function testAMemoryChangedMeanwhileStaysStale(Closure $make): void
    {
        [$store, $vectors] = $make();
        $memory = self::add($store, 'Esti kör');
        $read = $vectors->stale(10)[0];

        self::addNote($store, $memory, 'Windy.');
        $vectors->keep($read, 'old hash', new Embedding(self::MODEL, TestVectors::along(1)));

        $stale = $vectors->stale(10);
        self::assertCount(1, $stale);
        self::assertSame('old hash', $stale[0]->keptHash);
        self::assertGreaterThan($read->change, $stale[0]->change);
    }

    /** @param Closure(): array{MemoryStore, MemoryVectors} $make */
    #[DataProvider('stores')]
    public function testAVectorConfirmedStaysAndOneChangedMeanwhileStaysStale(Closure $make): void
    {
        [$store, $vectors] = $make();
        $first = self::add($store, 'Esti kör');
        $second = self::add($store, 'Reggeli kör');
        foreach ($vectors->stale(10) as $stale) {
            $vectors->keep($stale, 'hash', new Embedding(self::MODEL, TestVectors::along(1)));
        }
        self::addNote($store, $first, 'a');
        self::addNote($store, $second, 'b');
        $stale = $vectors->stale(10);
        self::addNote($store, $first, 'c');

        foreach ($stale as $one) {
            $vectors->unchanged($one);
        }

        $left = $vectors->stale(10);
        self::assertCount(1, $left);
        self::assertSame($first->asString(), $left[0]->memory->asString());
        self::assertSame('hash', $left[0]->keptHash);
    }

    /** @param Closure(): array{MemoryStore, MemoryVectors} $make */
    #[DataProvider('stores')]
    public function testTheLatestChangedComesFirstAtMostAsManyAsAsked(Closure $make): void
    {
        [$store, $vectors] = $make();
        $one = self::add($store, 'Egy');
        self::add($store, 'Kettő');
        $three = self::add($store, 'Három');
        self::addNote($store, $one, 'again');

        $stale = $vectors->stale(2);

        self::assertSame(
            [$one->asString(), $three->asString()],
            array_map(static fn (StaleMemory $memory): string => $memory->memory->asString(), $stale),
        );
        self::assertCount(3, $vectors->stale(10));
    }

    /** @param Closure(): array{MemoryStore, MemoryVectors} $make */
    #[DataProvider('stores')]
    public function testADeletedMemoryHasNoKindAndLosesItsVector(Closure $make): void
    {
        [$store, $vectors] = $make();
        $memory = self::add($store, 'Esti kör');
        $vectors->keep($vectors->stale(10)[0], 'hash', new Embedding(self::MODEL, TestVectors::along(1)));
        self::delete($store, $memory);

        $stale = $vectors->stale(10);
        self::assertCount(1, $stale);
        self::assertNull($stale[0]->kind);
        self::assertTrue($stale[0]->isGone());

        $vectors->remove($stale[0]);

        self::assertSame([], $vectors->stale(10));
    }

    /** @param Closure(): array{MemoryStore, MemoryVectors} $make */
    #[DataProvider('stores')]
    public function testAVectorIsNotRemovedWhenTheMemoryWasRestoredMeanwhile(Closure $make): void
    {
        [$store, $vectors] = $make();
        $memory = self::add($store, 'Esti kör');
        $vectors->keep($vectors->stale(10)[0], 'hash', new Embedding(self::MODEL, TestVectors::along(1)));
        self::delete($store, $memory);
        $stale = $vectors->stale(10)[0];
        self::restore($store, $memory);

        $vectors->remove($stale);

        $left = $vectors->stale(10);
        self::assertCount(1, $left);
        self::assertSame(Kind::Note, $left[0]->kind);
        self::assertSame('hash', $left[0]->keptHash);
    }

    /** @param Closure(): array{MemoryStore, MemoryVectors} $make */
    #[DataProvider('stores')]
    public function testMarkingEverythingStaleForgetsTheHashesAndCountsDeletedMemoriesToo(Closure $make): void
    {
        [$store, $vectors] = $make();
        $kept = self::add($store, 'Esti kör');
        $deleted = self::add($store, 'Régi kör');
        foreach ($vectors->stale(10) as $stale) {
            $vectors->keep($stale, 'hash', new Embedding(self::MODEL, TestVectors::along(1)));
        }
        self::delete($store, $deleted);
        $vectors->remove($vectors->stale(10)[0]);

        $marked = $vectors->markAllStale();

        self::assertSame(2, $marked);
        $stale = $vectors->stale(10);
        self::assertEqualsCanonicalizing(
            [$kept->asString(), $deleted->asString()],
            array_map(static fn (StaleMemory $memory): string => $memory->memory->asString(), $stale),
        );
        foreach ($stale as $memory) {
            self::assertNull($memory->keptHash);
        }
    }

    /**
     * @param list<string> $aliases
     * @param list<string> $notes
     */
    private static function add(MemoryStore $store, string $title, array $aliases = [], array $notes = []): MemoryRef
    {
        $memory = new MemoryRef(Mind::Owner, $store->nextId());
        $changes = [RowChange::add(Table::Memories, self::row($memory, $title))];
        foreach ($aliases as $alias) {
            $row = TestRows::alias($store->nextId(), $memory, ['alias' => $alias]);
            $changes[] = RowChange::add(Table::Aliases, $row);
        }
        foreach ($notes as $note) {
            $changes[] = RowChange::add(Table::Notes, TestRows::note($store->nextId(), $memory, ['text' => $note]));
        }
        self::record($store, ...$changes);

        return $memory;
    }

    private static function addNote(MemoryStore $store, MemoryRef $memory, string $text): void
    {
        self::record($store, RowChange::add(
            Table::Notes,
            TestRows::note($store->nextId(), $memory, ['text' => $text]),
        ));
    }

    private static function delete(MemoryStore $store, MemoryRef $memory): void
    {
        $row = self::row($memory, self::title($store, $memory));
        self::record($store, RowChange::update(Table::Memories, $row, [...$row, 'deleted_at' => self::DELETED]));
    }

    private static function restore(MemoryStore $store, MemoryRef $memory): void
    {
        $row = self::row($memory, self::title($store, $memory));
        self::record($store, RowChange::update(Table::Memories, [...$row, 'deleted_at' => self::DELETED], $row));
    }

    private const string DELETED = '2026-12-20T12:00:00.000000+00:00';

    private static function title(MemoryStore $store, MemoryRef $memory): string
    {
        return $store->memory($memory)->title ?? '';
    }

    /** @return array<string, mixed> */
    private static function row(MemoryRef $memory, string $title): array
    {
        return TestRows::memory($memory->id, $memory->mind, [
            'kind' => 'note',
            'title' => $title,
            'evidence' => 'seen at dusk',
            'happened_from' => null,
            'happened_to' => null,
            'happened_shape' => null,
            'properties' => ['sport' => 'road_biking'],
            'deleted_at' => null,
        ]);
    }

    private static function record(MemoryStore $store, RowChange $first, RowChange ...$more): void
    {
        $action = new Action($store->nextId(), Maker::Owner, 'a vectors test', null, new DateTimeImmutable(), null);
        self::assertNull($store->record($action, [$first, ...array_values($more)]));
    }
}
