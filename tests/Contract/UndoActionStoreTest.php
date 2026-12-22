<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\AddNote\AddNote;
use App\Application\AddNote\Data\NoteToAdd;
use App\Application\ChangeMemory\ChangeMemory;
use App\Application\ChangeMemory\Data\MemoryChanges;
use App\Application\CreateMemory\CreateMemory;
use App\Application\CreateMemory\Data\NewMemory;
use App\Application\GetMemory\ReadModel\MemoryViews;
use App\Application\RecentActions\ReadModel\ActionHistory;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\Recorded;
use App\Application\UndoAction\Data\ActionToUndo;
use App\Application\UndoAction\Data\Undone;
use App\Application\UndoAction\Error\UndoBlocked;
use App\Application\UndoAction\UndoAction;
use App\Domain\Memory\Id;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Mind;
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
use Tkotosz\CloudEventsOutbox\SystemClock;
use Tkotosz\Container\Container;
use Turnout\Pipelines;

/**
 * Undoing an action through the memory store's own calls (the action as recorded, the later actions
 * and rows pointing at a memory, recording the reversed changes), in memory and in PostgreSQL: an
 * undone rename, an undone creation, the undo undone, and an undo that is in the way. PostgreSQL
 * runs when `TEST_DATABASE_URL` is set (`make test` sets it), in a schema of its own.
 */
final class UndoActionStoreTest extends TestCase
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
                MemoryStore::class => TestDatabase::store($pdo),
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
    public function testAnUndoneRenameIsReadBackWithItsOldTitleAndUndoingTheUndoBringsTheNewOneBack(Closure $make): void
    {
        $container = TestContainer::create($make());
        $pipelines = $container->get(Pipelines::class);
        $note = self::made($pipelines->run(CreateMemory::class, self::newNote('Water meter')));
        $rename = self::made($pipelines->run(ChangeMemory::class, new MemoryChanges(
            new By(Maker::Owner),
            $note->ref,
            ['title' => 'Gas meter'],
        )));

        $undone = self::undone($pipelines->run(UndoAction::class, self::undo($rename)));

        self::assertSame('Water meter', self::title($container, $note));
        self::assertSame('undo: change note "Water meter": title', self::reason($container, $undone->undo));
        self::assertEquals($undone->undo, $undone->takenBack->undoneBy);

        self::undone($pipelines->run(UndoAction::class, self::undoOf($undone)));

        self::assertSame('Gas meter', self::title($container, $note));
    }

    /** @param Closure(): array<string, object> $make */
    #[DataProvider('stores')]
    public function testAnUndoneCreationRemovesTheMemoryAndUndoingTheUndoBringsItBack(Closure $make): void
    {
        $container = TestContainer::create($make());
        $pipelines = $container->get(Pipelines::class);
        $note = self::made($pipelines->run(CreateMemory::class, self::newNote('Water meter')));

        $removal = self::undone($pipelines->run(UndoAction::class, self::undo($note)));

        self::assertNull(self::views($container)->view(self::ref($note), Mind::cases()));

        self::undone($pipelines->run(UndoAction::class, self::undoOf($removal)));

        self::assertSame('Water meter', self::title($container, $note));
    }

    /** @param Closure(): array<string, object> $make */
    #[DataProvider('stores')]
    public function testAnUndoIsRefusedWhileALaterNoteIsOnTheMemoryItWouldRemove(Closure $make): void
    {
        $container = TestContainer::create($make());
        $pipelines = $container->get(Pipelines::class);
        $note = self::made($pipelines->run(CreateMemory::class, self::newNote('Water meter')));
        self::made($pipelines->run(AddNote::class, new NoteToAdd(new By(Maker::Owner), $note->ref, '123.45 m3')));

        $refusal = $pipelines->run(UndoAction::class, self::undo($note));

        self::assertInstanceOf(UndoBlocked::class, $refusal);
        self::assertSame(['add a note to "Water meter"'], array_map(
            static fn ($action): string => $action->reason,
            $refusal->by,
        ));
        self::assertSame('Water meter', self::title($container, $note));
    }

    private static function newNote(string $title): NewMemory
    {
        return new NewMemory(new By(Maker::Owner), 'owner', 'note', $title, 'the owner said so');
    }

    private static function undo(Recorded $recorded): ActionToUndo
    {
        return new ActionToUndo(
            new By(Maker::Owner),
            ($recorded->action ?? self::fail('No action was recorded'))->asString(),
        );
    }

    private static function undoOf(Undone $undone): ActionToUndo
    {
        return new ActionToUndo(new By(Maker::Owner), $undone->undo->asString());
    }

    private static function made(mixed $result): Recorded
    {
        self::assertInstanceOf(Recorded::class, $result, print_r($result, true));

        return $result;
    }

    private static function undone(mixed $result): Undone
    {
        self::assertInstanceOf(Undone::class, $result, print_r($result, true));

        return $result;
    }

    private static function ref(Recorded $recorded): MemoryRef
    {
        $ref = MemoryRef::from($recorded->memory);

        return $ref instanceof MemoryRef ? $ref : self::fail("{$recorded->memory} is no memory");
    }

    private static function views(Container $container): MemoryViews
    {
        return $container->get(MemoryViews::class);
    }

    private static function title(Container $container, Recorded $recorded): string
    {
        $view = self::views($container)->view(self::ref($recorded), Mind::cases());

        return ($view ?? self::fail("{$recorded->memory} is gone"))->memory->title;
    }

    private static function reason(Container $container, Id $action): string
    {
        $store = $container->get(MemoryStore::class);

        return ($store->recorded($action) ?? self::fail('No such action'))->action->reason;
    }
}
