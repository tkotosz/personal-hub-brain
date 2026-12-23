<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\ChangeLog;

use App\Domain\ChangeLog\Action;
use App\Domain\ChangeLog\Announcements;
use App\Domain\ChangeLog\MemoryNow;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\RowKey;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\Mind;
use App\Tests\Support\TestRows;
use LogicException;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** The edges of what an action announces that the scenarios leave out (features/announcements.feature has the rest). */
final class AnnouncementsTest extends TestCase
{
    private const string A = '00000000-0000-7000-8000-00000000000a';
    private const string B = '00000000-0000-7000-8000-00000000000b';
    private const string DELETED = '2026-12-20T15:00:00.000000+00:00';

    public function testTheTouchedMemoriesAreEachOnceInTheOrderMet(): void
    {
        $a = self::ref(Mind::Owner, self::A);
        $b = self::ref(Mind::Claude, self::B);
        $note = TestRows::note(TestRows::id('00000000-0000-7000-8000-000000000001'), $a);
        $moved = [...$note, 'mind' => 'claude', 'memory_id' => self::B];

        $touched = Announcements::touched([
            RowChange::update(Table::Notes, $note, $moved),
            RowChange::add(Table::Links, TestRows::link(TestRows::id('00000000-0000-7000-8000-000000000002'), $b, $a)),
            RowChange::add(Table::Aliases, TestRows::alias(TestRows::id('00000000-0000-7000-8000-000000000003'), $a)),
        ]);

        self::assertSame(
            ['owner/' . self::A, 'claude/' . self::B],
            array_map(static fn (MemoryRef $ref): string => $ref->asString(), $touched),
        );
    }

    public function testARowWithoutAMemoryIsABug(): void
    {
        $this->expectException(LogicException::class);

        Announcements::touched([RowChange::recorded(
            new RowKey(Table::Notes, Mind::Owner, TestRows::id(self::A)),
            ['mind' => 'owner', 'id' => self::A, 'memory_id' => 'nope'],
            null,
        )]);
    }

    public function testARemovedMemoryTakesItsKindFromItsRow(): void
    {
        $row = TestRows::memory(TestRows::id(self::A), Mind::Claude, ['kind' => 'topic']);

        $announced = Announcements::of(self::action(), [RowChange::remove(Table::Memories, $row)], [
            new MemoryNow(self::ref(Mind::Claude, self::A), null, [], [], []),
        ]);

        self::assertCount(1, $announced);
        self::assertSame('brain.memory.deleted', $announced[0]->type);
        self::assertSame('topic', $announced[0]->data['kind']);
        self::assertSame('claude', $announced[0]->data['mind']);
    }

    public function testADeletionWithoutAMergeLinkIsNotAMergeAndAMergeLinkOfAnotherMemoryIsNotEither(): void
    {
        $row = TestRows::memory(TestRows::id(self::A));
        $other = TestRows::memory(TestRows::id(self::B));
        $changes = [
            RowChange::update(Table::Memories, $row, [...$row, 'deleted_at' => self::DELETED]),
            RowChange::add(Table::Links, TestRows::link(
                TestRows::id('00000000-0000-7000-8000-000000000002'),
                self::ref(Mind::Owner, self::B),
                self::ref(Mind::Owner, self::A),
                ['type' => 'merged_into'],
            )),
            RowChange::update(Table::Memories, $other, [...$other, 'deleted_at' => self::DELETED]),
        ];

        $announced = Announcements::of(self::action(), $changes, [
            self::now($row, deleted: true),
            self::now($other, deleted: true),
        ]);

        $types = array_map(static fn ($a): string => $a->type, $announced);
        self::assertSame([
            'brain.memory.deleted',
            'brain.searchDocument.deleted',
            'brain.memory.merged',
            'brain.searchDocument.deleted',
        ], $types);
        self::assertSame('owner/' . self::A, $announced[2]->data['intoId'] ?? null);
    }

    public function testAnItemOfAMemoryWithoutARowChangeChangesIt(): void
    {
        $row = TestRows::memory(TestRows::id(self::A), Mind::Claude);
        $note = TestRows::note(TestRows::id('00000000-0000-7000-8000-000000000001'), self::ref(Mind::Claude, self::A));

        $announced = Announcements::of(self::action(), [RowChange::add(Table::Notes, $note)], [self::now($row)]);

        self::assertSame(['brain.memory.changed'], array_map(static fn ($a): string => $a->type, $announced));
    }

    public function testAMemoryNoRowTellsTheKindOfIsLeftOut(): void
    {
        $note = TestRows::note(TestRows::id('00000000-0000-7000-8000-000000000001'), self::ref(Mind::Claude, self::A));

        $announced = Announcements::of(self::action(), [RowChange::add(Table::Notes, $note)], [
            new MemoryNow(self::ref(Mind::Claude, self::A), null, [], [], []),
        ]);

        self::assertSame([], $announced);
    }

    public function testADeletedMemoryIsRestoredAndAnUnrelatedFieldChangeIsAChange(): void
    {
        $row = TestRows::memory(TestRows::id(self::A), Mind::Owner, ['deleted_at' => self::DELETED]);
        $restored = [...$row, 'deleted_at' => null];
        $renamed = [...$restored, 'title' => 'Renamed'];

        $back = Announcements::of(self::action(), [RowChange::update(Table::Memories, $row, $restored)], [
            self::now($restored),
        ]);
        $changed = Announcements::of(self::action(), [RowChange::update(Table::Memories, $restored, $renamed)], [
            self::now($renamed),
        ]);

        self::assertSame('brain.memory.restored', $back[0]->type);
        self::assertSame('brain.searchDocument.updated', $back[1]->type);
        self::assertSame('brain.memory.changed', $changed[0]->type);
    }

    /** @param array<string, mixed> $row */
    private static function now(array $row, bool $deleted = false): MemoryNow
    {
        $memory = Memory::fromRow([...$row, 'deleted_at' => $deleted ? self::DELETED : $row['deleted_at']]);
        if (!$memory instanceof Memory) {
            throw new LogicException("{$memory->field} {$memory->problem}");
        }

        return new MemoryNow($memory->ref, $memory, [], [], []);
    }

    private static function ref(Mind $mind, string $id): MemoryRef
    {
        return new MemoryRef($mind, TestRows::id($id));
    }

    private static function action(): Action
    {
        return new Action(
            TestRows::id('00000000-0000-7000-8000-0000000000ff'),
            Maker::Automations,
            'a test',
            null,
            new DateTimeImmutable('2026-12-20T14:00:00Z'),
            null,
        );
    }
}
