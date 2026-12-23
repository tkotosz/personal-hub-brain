<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\ChangeLog\Action;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Mind;
use App\Infrastructure\Memory\InMemoryMemoryStore;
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
 * Both memory stores announce the same for the same changes: the in-memory one the application
 * tests use (a list), and PostgreSQL (the outbox table, in the change's transaction). What a
 * change announces is the rules of `Announcements`, unit tested; here, that each store makes
 * them for a create, a delete, a merge and a resend, and keeps nothing for a refused change.
 *
 * @phpstan-type Announced array{type: string, subject: string, data: array<mixed>}
 * @phpstan-type Made array{MemoryStore, Closure(list<Announced>=): list<Announced>}
 */
final class AnnouncementsTest extends TestCase
{
    private const string DELETED = '2026-12-20T15:00:00.000000+00:00';

    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): Made}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static function (): array {
            $store = new InMemoryMemoryStore();

            return [$store, static fn (array $before = []): array => self::since($before, array_map(
                static fn ($a): array => ['type' => $a->type, 'subject' => $a->subject, 'data' => $a->data],
                $store->announced(),
            ))];
        }];
        yield 'PostgreSQL' => [static function (): array {
            $pdo = self::$pdo = TestDatabase::migrated();
            $store = TestDatabase::store($pdo);

            return [$store, static fn (array $before = []): array => self::since($before, TestDatabase::outbox($pdo))];
        }];
    }

    /**
     * What was announced since `$before`, sorted by type and subject: the announcements without the
     * ones `$before` held (each taken away once).
     *
     * @param array<mixed> $before
     * @param list<Announced> $all
     * @return list<Announced>
     */
    private static function since(array $before, array $all): array
    {
        foreach ($before as $old) {
            $at = array_search($old, $all, true);
            if ($at !== false) {
                unset($all[$at]);
            }
        }
        $since = array_values($all);
        usort($since, static fn (array $a, array $b): int => [$a['type'], $a['subject']]
            <=> [$b['type'], $b['subject']]);

        return $since;
    }

    protected function tearDown(): void
    {
        if (self::$pdo !== null) {
            TestDatabase::drop(self::$pdo);
            self::$pdo = null;
        }
    }

    /** @param Closure(): Made $make */
    #[DataProvider('stores')]
    public function testACreateAnnouncesTheMemoryAndItsSearchDocument(Closure $make): void
    {
        [$store, $announced] = $make();
        $memory = new MemoryRef(Mind::Owner, $store->nextId());
        $action = self::action($store);

        $store->record($action, [
            RowChange::add(Table::Memories, TestRows::memory($memory->id, Mind::Owner, ['kind' => 'topic'])),
            RowChange::add(Table::Notes, TestRows::note($store->nextId(), $memory, ['text' => 'First'])),
            RowChange::add(Table::Aliases, TestRows::alias($store->nextId(), $memory, ['alias' => 'the loop'])),
        ]);

        $id = $memory->asString();
        self::assertSame([
            ['type' => 'brain.memory.created', 'subject' => $id, 'data' => [
                'id' => $id,
                'mind' => 'owner',
                'kind' => 'topic',
                'actionId' => $action->id->asString(),
                'madeBy' => 'claude',
            ]],
            ['type' => 'brain.searchDocument.updated', 'subject' => $id, 'data' => [
                'type' => 'memory',
                'id' => $id,
                'title' => 'Vízóra leolvasás, Örs vezér tere',
                'text' => 'First',
                'link' => "/brain/memories/{$id}",
                'date' => '2026-06-01T08:00:00.000Z',
                'keywords' => ['topic', 'the loop'],
                'described' => true,
            ]],
        ], $announced());
    }

    /** @param Closure(): Made $make */
    #[DataProvider('stores')]
    public function testADeleteAnnouncesItAndAClaudeMemoryNoSearchDocument(Closure $make): void
    {
        [$store, $announced] = $make();
        $owners = new MemoryRef(Mind::Owner, $store->nextId());
        $claudes = new MemoryRef(Mind::Claude, $store->nextId());
        $ownersRow = TestRows::memory($owners->id);
        $claudesRow = TestRows::memory($claudes->id, Mind::Claude);
        $store->record(self::action($store), [
            RowChange::add(Table::Memories, $ownersRow),
            RowChange::add(Table::Memories, $claudesRow),
        ]);
        $before = $announced();
        $action = self::action($store);

        $store->record($action, [
            RowChange::update(Table::Memories, $ownersRow, [...$ownersRow, 'deleted_at' => self::DELETED]),
            RowChange::update(Table::Memories, $claudesRow, [...$claudesRow, 'deleted_at' => self::DELETED]),
        ]);

        self::assertSame(
            [
                ['brain.memory.deleted', $claudes->asString()],
                ['brain.memory.deleted', $owners->asString()],
                ['brain.searchDocument.deleted', $owners->asString()],
            ],
            array_map(static fn (array $a): array => [$a['type'], $a['subject']], $announced($before)),
        );
        self::assertSame(
            ['type' => 'memory', 'id' => $owners->asString()],
            $announced($before)[2]['data'],
        );
    }

    /** @param Closure(): Made $make */
    #[DataProvider('stores')]
    public function testAMergeAnnouncesBothMemories(Closure $make): void
    {
        [$store, $announced] = $make();
        $kept = new MemoryRef(Mind::Owner, $store->nextId());
        $gone = new MemoryRef(Mind::Owner, $store->nextId());
        $keptRow = TestRows::memory($kept->id);
        $goneRow = TestRows::memory($gone->id, Mind::Owner, ['title' => 'Vízóra']);
        $note = TestRows::note($store->nextId(), $gone, ['text' => 'moves']);
        $store->record(self::action($store), [
            RowChange::add(Table::Memories, $keptRow),
            RowChange::add(Table::Memories, $goneRow),
            RowChange::add(Table::Notes, $note),
        ]);
        $before = $announced();
        $merge = self::action($store);

        $store->record($merge, [
            RowChange::update(Table::Notes, $note, [...$note, 'memory_id' => $kept->id->asString()]),
            RowChange::update(Table::Memories, $goneRow, [...$goneRow, 'deleted_at' => self::DELETED]),
            RowChange::add(Table::Links, TestRows::link($store->nextId(), $gone, $kept, ['type' => 'merged_into'])),
        ]);

        $made = $announced($before);
        $types = array_map(static fn (array $a): string => "{$a['type']} {$a['subject']}", $made);
        self::assertSame([
            "brain.memory.changed {$kept->asString()}",
            "brain.memory.merged {$gone->asString()}",
            "brain.searchDocument.deleted {$gone->asString()}",
            "brain.searchDocument.updated {$kept->asString()}",
        ], $types);
        self::assertSame(
            ['id' => $gone->asString(), 'mind' => 'owner', 'kind' => 'note', 'actionId' => $merge->id->asString(),
                'madeBy' => 'claude', 'intoId' => $kept->asString()],
            $made[1]['data'],
        );
        self::assertSame('moves', $made[3]['data']['text'] ?? null);
    }

    /** @param Closure(): Made $make */
    #[DataProvider('stores')]
    public function testAResendAnnouncesTheOwnersLiveMemoriesAndCompletes(Closure $make): void
    {
        [$store, $announced] = $make();
        $live = new MemoryRef(Mind::Owner, $store->nextId());
        $deleted = new MemoryRef(Mind::Owner, $store->nextId());
        $claudes = new MemoryRef(Mind::Claude, $store->nextId());
        $store->record(self::action($store), [
            RowChange::add(Table::Memories, TestRows::memory($live->id)),
            RowChange::add(Table::Memories, TestRows::memory($deleted->id, Mind::Owner, [
                'deleted_at' => '2026-12-20T15:00:00.000000+00:00',
            ])),
            RowChange::add(Table::Memories, TestRows::memory($claudes->id, Mind::Claude)),
        ]);
        $before = $announced();

        $count = $store->resendSearchDocuments('reindex-1');

        self::assertSame(1, $count);
        $sent = $announced($before);
        self::assertSame(
            [['brain.searchDocument.updated', $live->asString()], ['brain.searchReindex.completed', 'reindex-1']],
            array_map(static fn (array $a): array => [$a['type'], $a['subject']], $sent),
        );
        self::assertSame(['reindexId' => 'reindex-1', 'count' => 1], $sent[1]['data']);
    }

    /** @param Closure(): Made $make */
    #[DataProvider('stores')]
    public function testARefusedChangeAnnouncesNothing(Closure $make): void
    {
        [$store, $announced] = $make();
        $memory = new MemoryRef(Mind::Owner, $store->nextId());
        $row = TestRows::memory($memory->id);

        $refused = $store->record(
            self::action($store),
            [RowChange::update(Table::Memories, $row, [...$row, 'title' => 'Never'])],
        );

        self::assertNotNull($refused);
        self::assertSame([], $announced());
    }

    /** @param Closure(): Made $make */
    #[DataProvider('stores')]
    public function testANotesComeOldestFirst(Closure $make): void
    {
        [$store] = $make();
        $memory = new MemoryRef(Mind::Owner, $store->nextId());
        $later = $store->nextId();
        $earlier = $store->nextId();
        $other = new MemoryRef(Mind::Owner, $store->nextId());
        $store->record(self::action($store), [
            RowChange::add(Table::Memories, TestRows::memory($memory->id)),
            RowChange::add(Table::Memories, TestRows::memory($other->id)),
            RowChange::add(Table::Notes, TestRows::note($later, $memory, [
                'written_at' => '2026-12-20T12:00:01.000000+00:00',
            ])),
            RowChange::add(Table::Notes, TestRows::note($earlier, $memory)),
            RowChange::add(Table::Notes, TestRows::note($store->nextId(), $other)),
        ]);

        self::assertSame(
            [$earlier->asString(), $later->asString()],
            array_map(static fn ($note): string => $note->id->asString(), $store->notesOf($memory)),
        );
        self::assertSame([], $store->notesOf(new MemoryRef(Mind::Owner, $store->nextId())));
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
