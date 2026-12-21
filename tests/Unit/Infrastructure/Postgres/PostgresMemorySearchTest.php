<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Postgres;

use App\Application\SearchMemories\ReadModel\SearchFilters;
use App\Application\SearchMemories\ReadModel\SearchHit;
use App\Domain\ChangeLog\Action;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\Mind;
use App\Infrastructure\Postgres\PostgresMemorySearch;
use App\Infrastructure\Postgres\PostgresMemoryStore;
use App\Infrastructure\Postgres\PostgresRows;
use App\Tests\Support\TestDatabase;
use App\Tests\Support\TestRows;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Tkotosz\CloudEventsOutbox\SystemClock;

/**
 * What only PostgreSQL's search does (migrations/005-search.sql): word forms (Hungarian and
 * English), a near spelling, an exact spelling above an accent-free one, and a search row that
 * follows its memory, its notes and its aliases, whatever changes them.
 */
final class PostgresMemorySearchTest extends TestCase
{
    private PDO $pdo;
    private PostgresMemoryStore $store;

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::migrated();
        $this->store = new PostgresMemoryStore($this->pdo, new PostgresRows($this->pdo), new SystemClock());
    }

    protected function tearDown(): void
    {
        TestDatabase::drop($this->pdo);
    }

    /** @return iterable<string, array{string, string}> */
    public static function forms(): iterable
    {
        yield 'a Hungarian form' => ['Futás a Margitszigeten', 'futások'];
        yield 'a Hungarian form the stemmer misses, found without accents' => ['Vízóra leolvasás', 'vízórát'];
        yield 'an English form' => ['Afternoon ride', 'rides'];
        yield 'a near spelling' => ['the Balaton loop', 'balatn'];
    }

    #[DataProvider('forms')]
    public function testAnotherFormOfTheWordFindsTheMemory(string $title, string $words): void
    {
        $memory = $this->add($title);
        $this->add('Something else');

        self::assertSame([$memory->asString()], $this->found($words));
    }

    public function testTheExactSpellingComesBeforeTheAccentFreeOne(): void
    {
        $accentFree = $this->add('Kor');
        $exact = $this->add('Kör');

        self::assertSame([$exact->asString(), $accentFree->asString()], $this->found('kör'));
    }

    public function testASearchRowFollowsItsMemoryItsNotesAndItsAliases(): void
    {
        $memory = $this->add('Vízóra');
        self::assertSame(
            ['title' => 'Vízóra', 'aliases' => '{}', 'notes' => '', 'deleted' => false],
            $this->row($memory),
        );

        $note = RowChange::add(
            Table::Notes,
            TestRows::note($this->store->nextId(), $memory, ['text' => 'Szerviz kell']),
        );
        $alias = RowChange::add(
            Table::Aliases,
            TestRows::alias($this->store->nextId(), $memory, ['alias' => 'Mérő']),
        );
        $this->record($note, $alias);
        self::assertSame(
            ['title' => 'Vízóra', 'aliases' => '{Mérő}', 'notes' => 'Szerviz kell', 'deleted' => false],
            $this->row($memory),
        );
        self::assertSame([$memory->asString()], $this->found('szerviz'));
        self::assertSame([$memory->asString()], $this->found('mero'));

        // an undo records the reverse of what was done
        $this->record($note->reversed());
        self::assertSame([], $this->found('szerviz'));
        self::assertSame([$memory->asString()], $this->found('mero'));
        $this->record($alias->reversed());
        self::assertSame([], $this->found('mero'));
        $this->record($note);
        self::assertSame([$memory->asString()], $this->found('szerviz'));

        $before = TestRows::memory($memory->id, Mind::Owner, self::plain('Vízóra'));
        $renamed = [...$before, 'title' => 'Gázóra'];
        $this->record(RowChange::update(Table::Memories, $before, $renamed));
        self::assertSame('Gázóra', $this->row($memory)['title'] ?? null);
        self::assertSame([$memory->asString()], $this->found('gázóra'));
        self::assertSame([], $this->found('vízóra'));

        $deleted = [...$renamed, 'deleted_at' => '2026-12-20T12:00:00.000000+00:00'];
        $this->record(RowChange::update(Table::Memories, $renamed, $deleted));
        self::assertTrue($this->row($memory)['deleted'] ?? null);

        $this->record(RowChange::update(Table::Memories, $deleted, $renamed));
        self::assertFalse($this->row($memory)['deleted'] ?? null);
    }

    public function testASearchRowIsGoneWithItsMemory(): void
    {
        $memory = $this->add('Vízóra');
        self::assertNotNull($this->row($memory));

        $row = TestRows::memory($memory->id, Mind::Owner, self::plain('Vízóra'));
        $this->record(RowChange::remove(Table::Memories, $row));

        self::assertNull($this->row($memory));
    }

    /** @return list<string> */
    private function found(string $words): array
    {
        $hits = new PostgresMemorySearch($this->pdo)->search(
            new SearchFilters($words, [Mind::Owner], null, null, null, false, 20),
        );

        return array_map(static fn (SearchHit $hit): string => $hit->memory->asString(), $hits->hits);
    }

    /** @return array<string, mixed>|null */
    private function row(?MemoryRef $memory): ?array
    {
        $statement = $this->pdo->query('SELECT title, aliases::text AS aliases, notes, deleted FROM memory_search'
            . ($memory === null ? '' : " WHERE memory_id = '{$memory->id->asString()}'"));
        $row = $statement === false ? false : $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private function add(string $title, ?string $evidence = null): MemoryRef
    {
        $memory = new MemoryRef(Mind::Owner, $this->store->nextId());
        $this->record(RowChange::add(Table::Memories, TestRows::memory($memory->id, Mind::Owner, [
            ...self::plain($title),
            'evidence' => $evidence,
        ])));

        return $memory;
    }

    /**
     * @return array<string, mixed>
     */
    private static function plain(string $title): array
    {
        return [
            'title' => $title,
            'evidence' => null,
            'happened_from' => null,
            'happened_to' => null,
            'happened_shape' => null,
            'recorded_shape' => null,
            'properties' => [],
        ];
    }

    private function record(RowChange $first, RowChange ...$more): void
    {
        $id = $this->store->nextId();
        $action = new Action($id, Maker::Owner, 'a search test', null, new DateTimeImmutable(), null);
        self::assertNull($this->store->record($action, [$first, ...array_values($more)]));
    }
}
