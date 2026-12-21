<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\AddAlias\AddAlias;
use App\Application\AddAlias\Data\AliasToAdd;
use App\Application\AddNote\AddNote;
use App\Application\AddNote\Data\NoteToAdd;
use App\Application\CreateMemory\CreateMemory;
use App\Application\CreateMemory\Data\NewMemory;
use App\Application\GetMemory\ReadModel\MemoryView;
use App\Application\GetMemory\ReadModel\MemoryViews;
use App\Application\LinkMemories\Data\LinkToMake;
use App\Application\LinkMemories\LinkMemories;
use App\Application\MergeMemories\Data\MemoriesToMerge;
use App\Application\MergeMemories\Data\Merged;
use App\Application\MergeMemories\MergeMemories;
use App\Application\RecentActions\ReadModel\ActionHistory;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\Recorded;
use App\Application\UndoAction\Data\ActionToUndo;
use App\Application\UndoAction\Data\Undone;
use App\Application\UndoAction\UndoAction;
use App\Application\UnmergeMemories\Data\MergeToTakeBack;
use App\Application\UnmergeMemories\Data\Unmerged;
use App\Application\UnmergeMemories\UnmergeMemories;
use App\Domain\ChangeLog\Action;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use App\Infrastructure\Memory\InMemoryActionHistory;
use App\Infrastructure\Memory\InMemoryMemoryStore;
use App\Infrastructure\Memory\InMemoryMemoryViews;
use App\Infrastructure\Postgres\PostgresActionHistory;
use App\Infrastructure\Postgres\PostgresMemoryStore;
use App\Infrastructure\Postgres\PostgresMemoryViews;
use App\Infrastructure\Postgres\PostgresRows;
use App\Tests\Support\TestDatabase;
use App\Tests\TestContainer;
use Closure;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Tkotosz\CloudEventsOutbox\SystemClock;
use Tkotosz\Container\Container;
use Turnout\Pipelines;

/**
 * A merge recorded through the memory store, in memory and in PostgreSQL: what it moved is read
 * back from the store, undoing it brings both memories back as they were, and unmerging it does
 * where a note changed since. PostgreSQL runs when `TEST_DATABASE_URL` is set (`make test` sets
 * it), in a schema of its own.
 */
final class MergeStoreTest extends TestCase
{
    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): array<string, object>}> the services that differ, by class */
    public static function stores(): iterable
    {
        yield 'in memory' => [static function (): array {
            $store = new InMemoryMemoryStore();

            return [
                MemoryStore::class => $store,
                MemoryViews::class => new InMemoryMemoryViews($store),
                ActionHistory::class => new InMemoryActionHistory($store),
            ];
        }];
        yield 'PostgreSQL' => [static function (): array {
            $pdo = self::$pdo = TestDatabase::migrated();

            return [
                MemoryStore::class => new PostgresMemoryStore($pdo, new PostgresRows($pdo), new SystemClock()),
                MemoryViews::class => new PostgresMemoryViews($pdo, new PostgresRows($pdo)),
                ActionHistory::class => new PostgresActionHistory($pdo),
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

    /** @param Closure(): array<string, object> $make */
    #[DataProvider('stores')]
    public function testAMergeMovesWhatTheMemoryMergedHeldAndUndoingItBringsBothBack(Closure $make): void
    {
        $container = TestContainer::create($make());
        $pipelines = $container->get(Pipelines::class);
        [$kept, $gone, $flat] = self::memories($pipelines);

        $merged = $pipelines->run(MergeMemories::class, new MemoriesToMerge(new By(Maker::Owner), $kept, $gone, false));

        self::assertInstanceOf(Merged::class, $merged, print_r($merged, true));
        self::assertSame(
            [1, 1, 1],
            [$merged->summary->notes, $merged->summary->aliases, $merged->summary->links],
        );
        $after = self::view($container, $kept);
        self::assertSame(['123.45 m3'], array_map(static fn ($note): string => $note->text, $after->notes));
        self::assertSame(['The meter'], array_map(static fn ($alias): string => $alias->name, $after->aliases));
        self::assertTrue(self::view($container, $gone)->memory->isDeleted());

        $undone = $pipelines->run(UndoAction::class, new ActionToUndo(
            new By(Maker::Owner),
            ($merged->action ?? self::fail('No action was recorded'))->asString(),
        ));

        self::assertInstanceOf(Undone::class, $undone, print_r($undone, true));
        self::assertFalse(self::view($container, $gone)->memory->isDeleted());
        self::assertCount(1, self::view($container, $gone)->notes);
        self::assertCount(0, self::view($container, $kept)->notes);
        self::assertCount(1, self::view($container, $gone)->links, "the link to {$flat} is back on the memory merged");
    }

    /** @param Closure(): array<string, object> $make */
    #[DataProvider('stores')]
    public function testAMergeIsUnmergedWhereANoteChangedSince(Closure $make): void
    {
        $container = TestContainer::create($make());
        $pipelines = $container->get(Pipelines::class);
        [$kept, $gone] = self::memories($pipelines);
        $merged = $pipelines->run(MergeMemories::class, new MemoriesToMerge(new By(Maker::Owner), $kept, $gone, false));
        self::assertInstanceOf(Merged::class, $merged, print_r($merged, true));
        $note = self::view($container, $kept)->notes[0];
        $store = $container->get(MemoryStore::class);
        $row = $note->toRow();
        $store->record(
            new Action(
                $store->nextId(),
                Maker::Owner,
                'rewrite note',
                null,
                new DateTimeImmutable(),
                null,
            ),
            [RowChange::update(
                Table::Notes,
                $row,
                [...$row, 'text' => '123.46 m3'],
            )],
        );

        $blocked = $pipelines->run(UndoAction::class, new ActionToUndo(
            new By(Maker::Owner),
            ($merged->action ?? self::fail('No action was recorded'))->asString(),
        ));
        $unmerged = $pipelines->run(UnmergeMemories::class, new MergeToTakeBack(
            new By(Maker::Owner),
            ($merged->action ?? self::fail('No action was recorded'))->asString(),
        ));

        self::assertNotInstanceOf(Undone::class, $blocked);
        self::assertInstanceOf(Unmerged::class, $unmerged, print_r($unmerged, true));
        self::assertFalse(self::view($container, $gone)->memory->isDeleted());
        $back = self::view($container, $gone)->notes;
        self::assertSame(['123.46 m3'], array_map(static fn ($note): string => $note->text, $back));
        self::assertCount(0, self::view($container, $kept)->notes);
    }

    /** @return array{string, string, string} the memory kept, the memory merged, a topic the merged one is linked to */
    private static function memories(Pipelines $pipelines): array
    {
        $kept = self::made($pipelines->run(CreateMemory::class, self::note('Water meter')));
        $gone = self::made($pipelines->run(CreateMemory::class, self::note('Vízóra')));
        $flat = self::made($pipelines->run(CreateMemory::class, self::note('The flat')));
        self::made($pipelines->run(AddNote::class, new NoteToAdd(new By(Maker::Owner), $gone->ref, '123.45 m3')));
        self::made($pipelines->run(AddAlias::class, new AliasToAdd(new By(Maker::Owner), $gone->ref, 'The meter')));
        self::made($pipelines->run(
            LinkMemories::class,
            new LinkToMake(new By(Maker::Owner), $gone->ref, $flat->ref, 'part_of'),
        ));

        return [$kept->ref, $gone->ref, $flat->ref];
    }

    private static function note(string $title): NewMemory
    {
        return new NewMemory(new By(Maker::Owner), 'owner', 'note', $title, 'the owner said so');
    }

    private static function made(mixed $result): Recorded
    {
        self::assertInstanceOf(Recorded::class, $result, print_r($result, true));

        return $result;
    }

    private static function view(Container $container, string $ref): MemoryView
    {
        $memory = MemoryRef::from($ref);
        self::assertInstanceOf(MemoryRef::class, $memory);
        $view = $container->get(MemoryViews::class)->view($memory);

        return $view ?? self::fail("{$ref} is gone");
    }
}
