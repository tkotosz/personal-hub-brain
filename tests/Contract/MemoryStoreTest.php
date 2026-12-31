<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\ChangeLog\Action;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\ChangeLog\RecordedAction;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\RowKey;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\Id;
use App\Domain\Memory\Kind;
use App\Domain\Memory\LinkType;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Mind;
use App\Domain\Memory\Moment;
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
 * Both memory stores behave the same: the in-memory one the application tests use, and
 * PostgreSQL. Every row comes back exactly as it was recorded; a change made against a row that
 * changed meanwhile changes nothing; the change log tells the same story. PostgreSQL runs when
 * `TEST_DATABASE_URL` is set (`make test` sets it): each case in a schema of its own, dropped after
 * it (`TestDatabase`).
 */
final class MemoryStoreTest extends TestCase
{
    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): MemoryStore}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static fn (): MemoryStore => new InMemoryMemoryStore()];
        yield 'PostgreSQL' => [static function (): MemoryStore {
            self::$pdo = TestDatabase::migrated();

            return TestDatabase::store(self::$pdo);
        }];
    }

    protected function tearDown(): void
    {
        if (self::$pdo !== null) {
            TestDatabase::drop(self::$pdo);
            self::$pdo = null;
        }
    }

    /** @param Closure(): MemoryStore $make */
    #[DataProvider('stores')]
    public function testEveryRowComesBackAsRecorded(Closure $make): void
    {
        $store = $make();
        [$memory, $row] = self::addMemory($store);
        $place = self::ref($store, Mind::Claude);
        $placeRow = TestRows::memory($place->id, Mind::Claude, ['kind' => 'place', 'happened_shape' => null]);
        [$noteId, $referenceId, $aliasId, $linkId] =
            [$store->nextId(), $store->nextId(), $store->nextId(), $store->nextId()];
        $address = 'hub://activities/' . uniqid();
        $note = TestRows::note($noteId, $memory);
        $reference = TestRows::reference($referenceId, $memory, ['address' => $address]);
        $alias = TestRows::alias($aliasId, $memory);
        $link = TestRows::link($linkId, $memory, $place);

        self::assertNull($store->record(self::action($store), [
            RowChange::add(Table::Memories, $placeRow),
            RowChange::add(Table::Notes, $note),
            RowChange::add(Table::References, $reference),
            RowChange::add(Table::Aliases, $alias),
            RowChange::add(Table::Links, $link),
        ]));

        self::assertSame($row, $store->memory($memory)?->toRow());
        self::assertSame($placeRow, $store->memory($place)?->toRow());
        self::assertSame($note, $store->note(Mind::Owner, $noteId)?->toRow());
        self::assertSame($reference, $store->reference(Mind::Owner, $referenceId)?->toRow());
        self::assertSame($reference, $store->referenceAt($address, Mind::cases())?->toRow());
        self::assertSame($alias, $store->alias(Mind::Owner, $aliasId)?->toRow());
        self::assertSame([$alias], array_map(static fn ($a): array => $a->toRow(), $store->aliasesOf($memory)));
        self::assertSame($link, $store->link(Mind::Owner, $linkId)?->toRow());
        self::assertSame($link, $store->linkBetween($memory, $place, LinkType::About)?->toRow());
        self::assertNull($store->linkBetween($memory, $place, LinkType::Related));
        self::assertNull($store->referenceAt('hub://activities/nobody', Mind::cases()));
    }

    /** @param Closure(): MemoryStore $make */
    #[DataProvider('stores')]
    public function testEveryMindKeepsMemoriesWithAllTheyHaveByItsOwnMaker(Closure $make): void
    {
        $store = $make();
        [$owners] = self::addMemory($store);
        foreach (Mind::cases() as $mind) {
            $by = ['made_by' => (Maker::agentOf($mind) ?? Maker::Owner)->value];
            $memory = self::ref($store, $mind);
            $row = TestRows::memory($memory->id, $mind, $by);
            $note = TestRows::note($store->nextId(), $memory, $by);
            $reference = TestRows::reference($store->nextId(), $memory, $by);
            $alias = TestRows::alias($store->nextId(), $memory, $by);
            $link = TestRows::link($store->nextId(), $memory, $owners, $by);

            self::assertNull($store->record(self::action($store), [
                RowChange::add(Table::Memories, $row),
                RowChange::add(Table::Notes, $note),
                RowChange::add(Table::References, $reference),
                RowChange::add(Table::Aliases, $alias),
                RowChange::add(Table::Links, $link),
            ]), $mind->value);

            self::assertSame($row, $store->memory($memory)?->toRow(), $mind->value);
        }
    }

    /** @param Closure(): MemoryStore $make */
    #[DataProvider('stores')]
    public function testAReferenceIsFoundInTheMindThatHoldsItAlone(Closure $make): void
    {
        $store = $make();
        $address = 'hub://activities/' . uniqid();
        $claudes = self::ref($store, Mind::Claude);
        $owners = self::ref($store);
        $claudesReference = TestRows::reference($store->nextId(), $claudes, ['address' => $address]);
        $ownersReference = TestRows::reference($store->nextId(), $owners, ['address' => $address]);
        $store->record(self::action($store), [
            RowChange::add(Table::Memories, TestRows::memory($claudes->id, Mind::Claude)),
            RowChange::add(Table::Memories, TestRows::memory($owners->id)),
            RowChange::add(Table::References, $claudesReference),
        ]);

        self::assertNull($store->referenceIn(Mind::Owner, $address), 'only Claude\'s mind holds it');
        self::assertSame($claudesReference, $store->referenceIn(Mind::Claude, $address)?->toRow());

        $store->record(self::action($store), [RowChange::add(Table::References, $ownersReference)]);

        self::assertSame($ownersReference, $store->referenceIn(Mind::Owner, $address)?->toRow());
        self::assertSame($claudesReference, $store->referenceIn(Mind::Claude, $address)?->toRow());
        $at = static fn (Mind $first, Mind $then): ?array => $store->referenceAt($address, [$first, $then])?->toRow();
        self::assertSame($ownersReference, $at(Mind::Owner, Mind::Claude), 'the mind named first');
        self::assertSame($claudesReference, $at(Mind::Claude, Mind::Owner));
        self::assertSame($claudesReference, $at(Mind::Gemini, Mind::Claude));
        self::assertNull($at(Mind::Gemini, Mind::ChatGpt));
    }

    /** @param Closure(): MemoryStore $make */
    #[DataProvider('stores')]
    public function testMemoriesStartingWithinASpanComeEarliestFirst(Closure $make): void
    {
        $store = $make();
        $start = new DateTimeImmutable('2026-06-01T08:00:00Z');
        $at = static fn (int $seconds): string => Moment::write($start->modify("+{$seconds} seconds"));
        $later = self::activity($store, $start, 60);
        $first = self::activity($store, $start, 0);
        // the same start: the lower id first, though it is recorded after
        $tieIds = [$store->nextId()->asString(), $store->nextId()->asString()];
        sort($tieIds);
        $tieLower = self::activity($store, $start, 30, ['id' => $tieIds[0]]);
        $tieHigher = self::activity($store, $start, 30, ['id' => $tieIds[1]]);
        $rows = [
            $later,
            $tieHigher,
            $tieLower,
            $first,
            self::activity($store, $start, 0, ['happened_from' => null, 'happened_to' => null]),
            self::activity($store, $start, 10, ['deleted_at' => $at(7200)]),
            self::activity($store, $start, 700),
            self::activity($store, $start, -200),
            TestRows::memory($store->nextId(), Mind::Owner, ['happened_from' => $at(30), 'happened_to' => $at(40)]),
            TestRows::memory($store->nextId(), Mind::Claude, [
                'kind' => 'activity',
                'properties' => ['sport' => 'cycling'],
                'happened_from' => $at(20),
                'happened_to' => $at(30),
            ]),
        ];
        self::assertNull($store->record(
            self::action($store),
            array_map(static fn (array $row): RowChange => RowChange::add(Table::Memories, $row), $rows),
        ));

        $found = $store->startingBetween(
            Mind::Owner,
            Kind::Activity,
            $start->modify('-90 seconds'),
            $start->modify('+90 seconds'),
        );

        self::assertSame(
            [$first, $tieLower, $tieHigher, $later],
            array_map(static fn ($memory): array => $memory->toRow(), $found),
        );
        self::assertSame([], $store->startingBetween(
            Mind::Owner,
            Kind::Activity,
            $start->modify('+61 seconds'),
            $start->modify('+699 seconds'),
        ));
        self::assertCount(
            4,
            $store->startingBetween(Mind::Owner, Kind::Activity, $start, $start->modify('+60 seconds')),
        );
    }

    /** @param Closure(): MemoryStore $make */
    #[DataProvider('stores')]
    public function testAChangeToARowChangedMeanwhileChangesNothing(Closure $make): void
    {
        $store = $make();
        [$memory, $row] = self::addMemory($store);
        $later = self::action($store);
        $store->record($later, [RowChange::update(Table::Memories, $row, [...$row, 'title' => 'Renamed'])]);

        $stale = self::action($store);
        $answer = $store->record($stale, [
            RowChange::update(Table::Memories, $row, [...$row, 'title' => 'Renamed again']),
        ]);

        self::assertEquals(new ChangedMeanwhile([new RowKey(Table::Memories, Mind::Owner, $memory->id)]), $answer);
        self::assertSame('Renamed', $store->memory($memory)?->title);
        self::assertNull($store->recorded($stale->id));
    }

    /** @param Closure(): MemoryStore $make */
    #[DataProvider('stores')]
    public function testARowAddedTwiceIsAChangeMeanwhile(Closure $make): void
    {
        $store = $make();
        [, $row] = self::addMemory($store);

        $answer = $store->record(self::action($store), [RowChange::add(Table::Memories, $row)]);

        self::assertInstanceOf(ChangedMeanwhile::class, $answer);
    }

    /** @param Closure(): MemoryStore $make */
    #[DataProvider('stores')]
    public function testTheChangeLogKeepsEachActionsChangesInOrderAndItsUndo(Closure $make): void
    {
        $store = $make();
        [$memory, $row] = self::addMemory($store);
        $noteId = $store->nextId();
        $note = TestRows::note($noteId, $memory);
        $renamed = [...$row, 'title' => 'Renamed'];
        $action = self::action($store, 'rename and note');
        $store->record($action, [
            RowChange::update(Table::Memories, $row, $renamed),
            RowChange::add(Table::Notes, $note),
        ]);
        $recorded = $store->recorded($action->id);

        self::assertNotNull($recorded);
        self::assertSame('rename and note', $recorded->action->reason);
        self::assertSame(Maker::Claude, $recorded->action->actor);
        self::assertSame('a test', $recorded->action->context);
        self::assertNull($recorded->undoneBy);
        self::assertEquals(
            [RowChange::update(Table::Memories, $row, $renamed), RowChange::add(Table::Notes, $note)],
            $recorded->changes,
        );

        $undo = self::action($store, 'undo', undoes: $action->id);
        $store->record($undo, [
            RowChange::remove(Table::Notes, $note),
            RowChange::update(Table::Memories, $renamed, $row),
        ]);

        self::assertEquals($undo->id, $store->recorded($action->id)?->undoneBy);
        self::assertEquals($action->id, $store->recorded($undo->id)?->action->undoes);
        self::assertSame($row, $store->memory($memory)?->toRow());
        self::assertNull($store->note(Mind::Owner, $noteId));
    }

    /** @param Closure(): MemoryStore $make */
    #[DataProvider('stores')]
    public function testTheLaterActionsChangingRowsAreFoundOldestFirst(Closure $make): void
    {
        $store = $make();
        [$memory, $row] = self::addMemory($store);
        [$other, $otherRow] = self::addMemory($store);
        $first = self::action($store, 'first');
        $store->record($first, [RowChange::update(Table::Memories, $row, [...$row, 'title' => 'One'])]);
        $elsewhere = self::action($store, 'elsewhere');
        $store->record($elsewhere, [RowChange::update(Table::Memories, $otherRow, [...$otherRow, 'title' => 'Other'])]);
        $second = self::action($store, 'second');
        $store->record($second, [
            RowChange::update(Table::Memories, [...$row, 'title' => 'One'], [...$row, 'title' => 'Two']),
        ]);
        $third = self::action($store, 'third');
        $store->record($third, [
            RowChange::update(Table::Memories, [...$row, 'title' => 'Two'], [...$row, 'title' => 'Three']),
        ]);
        $key = new RowKey(Table::Memories, Mind::Owner, $memory->id);

        self::assertSame(
            ['second', 'third'],
            array_map(static fn (Action $a): string => $a->reason, $store->laterActionsChanging($first->id, [$key])),
        );
        self::assertSame([], $store->laterActionsChanging($third->id, [$key]));
        self::assertSame([], $store->laterActionsChanging($first->id, []));
        self::assertSame(
            ['elsewhere', 'second', 'third'],
            array_map(
                static fn (Action $a): string => $a->reason,
                $store->laterActionsChanging($first->id, [$key, new RowKey(Table::Memories, Mind::Owner, $other->id)]),
            ),
        );
    }

    /** @param Closure(): MemoryStore $make */
    #[DataProvider('stores')]
    public function testTheRowsPointingAtAMemoryAreFound(Closure $make): void
    {
        $store = $make();
        [$place] = self::addMemory($store);
        [$elsewhere] = self::addMemory($store);
        $claudes = self::ref($store, Mind::Claude);
        $inThePlace = self::ref($store);
        [$noteId, $referenceId, $aliasId, $linkFromId, $linkToId] =
            [$store->nextId(), $store->nextId(), $store->nextId(), $store->nextId(), $store->nextId()];
        $note = TestRows::note($noteId, $place);
        $secondNoteId = $store->nextId();
        $reference = TestRows::reference($referenceId, $place, ['address' => 'hub://files/' . uniqid()]);
        $alias = TestRows::alias($aliasId, $place);
        $linkFrom = TestRows::link($linkFromId, $place, $elsewhere);
        $linkTo = TestRows::link($linkToId, $claudes, $place);
        $store->record(self::action($store), [
            RowChange::add(Table::Memories, TestRows::memory($claudes->id, Mind::Claude)),
            RowChange::add(Table::Memories, TestRows::memory($inThePlace->id, Mind::Owner, [
                'happened_in_mind' => 'owner',
                'happened_in_id' => $place->id->asString(),
            ])),
            RowChange::add(Table::Notes, $note),
            RowChange::add(Table::Notes, TestRows::note($secondNoteId, $place)),
            RowChange::add(Table::References, $reference),
            RowChange::add(Table::Aliases, $alias),
            RowChange::add(Table::Links, $linkFrom),
            RowChange::add(Table::Links, $linkTo),
        ]);

        $found = array_map(static fn (RowKey $key): string => $key->asString(), $store->rowsPointingAt($place));
        sort($found);
        $expected = [
            "memories/owner/{$inThePlace->id->asString()}",
            "memory_aliases/owner/{$aliasId->asString()}",
            "memory_links/claude/{$linkToId->asString()}",
            "memory_links/owner/{$linkFromId->asString()}",
            "memory_notes/owner/{$noteId->asString()}",
            "memory_notes/owner/{$secondNoteId->asString()}",
            "memory_references/owner/{$referenceId->asString()}",
        ];
        sort($expected);

        self::assertSame($expected, $found);
        self::assertSame([], $store->rowsPointingAt($inThePlace));
    }

    /** @param Closure(): MemoryStore $make */
    #[DataProvider('stores')]
    public function testEmptyPropertiesAndSmallCopiesStayJsonObjects(Closure $make): void
    {
        $store = $make();
        $memory = self::ref($store);
        $row = TestRows::memory($memory->id, Mind::Owner, ['properties' => []]);
        $referenceId = $store->nextId();
        $reference = TestRows::reference(
            $referenceId,
            $memory,
            ['address' => 'hub://files/' . uniqid(), 'small_copy' => []],
        );

        self::assertNull($store->record(self::action($store), [
            RowChange::add(Table::Memories, $row),
            RowChange::add(Table::References, $reference),
        ]));

        self::assertSame([], $store->memory($memory)?->properties);
        self::assertSame([], $store->reference(Mind::Owner, $referenceId)?->smallCopy);
    }

    /** @param Closure(): MemoryStore $make */
    #[DataProvider('stores')]
    public function testARefusedChangeLeavesTheStoreReadyForTheNext(Closure $make): void
    {
        $store = $make();
        [$memory, $row] = self::addMemory($store);
        self::assertInstanceOf(ChangedMeanwhile::class, $store->record(self::action($store), [
            RowChange::update(Table::Memories, [...$row, 'title' => 'Not what it is'], [...$row, 'title' => 'Never']),
        ]));

        self::assertNull($store->record(self::action($store), [
            RowChange::update(Table::Memories, $row, [...$row, 'title' => 'Renamed']),
        ]));
        self::assertSame('Renamed', $store->memory($memory)?->title);
    }

    /** @param Closure(): MemoryStore $make */
    #[DataProvider('stores')]
    public function testTheSameIdInBothMindsIsTwoMemories(Closure $make): void
    {
        $store = $make();
        $id = $store->nextId();
        self::assertNull($store->record(self::action($store), [
            RowChange::add(Table::Memories, TestRows::memory($id, Mind::Owner, ['title' => 'The owner\'s'])),
            RowChange::add(Table::Memories, TestRows::memory($id, Mind::Claude, ['title' => 'Claude\'s'])),
        ]));

        self::assertSame('The owner\'s', $store->memory(new MemoryRef(Mind::Owner, $id))?->title);
        self::assertSame('Claude\'s', $store->memory(new MemoryRef(Mind::Claude, $id))?->title);
    }

    /** @param Closure(): MemoryStore $make */
    #[DataProvider('stores')]
    public function testAMemorysAliasesComeInOrderAndLinksAreFoundByBothEnds(Closure $make): void
    {
        $store = $make();
        [$memory] = self::addMemory($store);
        [$other] = self::addMemory($store);
        [$third] = self::addMemory($store);
        self::assertNull($store->record(self::action($store), [
            RowChange::add(Table::Aliases, TestRows::alias($store->nextId(), $memory, ['alias' => 'the loop'])),
            RowChange::add(Table::Aliases, TestRows::alias($store->nextId(), $memory, ['alias' => 'Balaton'])),
            RowChange::add(Table::Aliases, TestRows::alias($store->nextId(), $other, ['alias' => 'another'])),
            RowChange::add(Table::Links, TestRows::link($store->nextId(), $memory, $other)),
        ]));

        self::assertSame(
            ['Balaton', 'the loop'],
            array_map(static fn ($alias): string => $alias->name, $store->aliasesOf($memory)),
        );
        self::assertNotNull($store->linkBetween($memory, $other, LinkType::About));
        self::assertNull($store->linkBetween($memory, $third, LinkType::About));
        self::assertNull($store->linkBetween($third, $other, LinkType::About));
    }

    /** @param Closure(): MemoryStore $make */
    #[DataProvider('stores')]
    public function testTheLinksOfATypeFromAMemoryComeOldestFirst(Closure $make): void
    {
        $store = $make();
        [$memory] = self::addMemory($store);
        [$other] = self::addMemory($store);
        [$third] = self::addMemory($store);
        self::assertNull($store->record(self::action($store), [
            RowChange::add(Table::Links, TestRows::link($store->nextId(), $memory, $other, [
                'type' => 'came_from', 'made_at' => '2026-12-20T13:00:01.000000+00:00',
            ])),
            RowChange::add(Table::Links, TestRows::link($store->nextId(), $memory, $third, ['type' => 'came_from'])),
            RowChange::add(Table::Links, TestRows::link($store->nextId(), $memory, $other)),
            RowChange::add(Table::Links, TestRows::link($store->nextId(), $other, $memory, ['type' => 'came_from'])),
        ]));

        self::assertSame(
            [$third->asString(), $other->asString()],
            array_map(static fn ($link): string => $link->to->asString(), $store->linksFrom(
                $memory,
                LinkType::CameFrom,
            )),
        );
        self::assertSame([], $store->linksFrom($third, LinkType::CameFrom));
    }

    /** @param Closure(): MemoryStore $make */
    #[DataProvider('stores')]
    public function testAMemorysReferencesComeOldestFirst(Closure $make): void
    {
        $store = $make();
        [$memory] = self::addMemory($store);
        [$other] = self::addMemory($store);
        $later = $store->nextId();
        $earlier = $store->nextId();
        self::assertNull($store->record(self::action($store), [
            RowChange::add(Table::References, TestRows::reference($later, $memory, [
                'added_at' => '2026-12-20T12:00:01.000000+00:00',
            ])),
            RowChange::add(Table::References, TestRows::reference($earlier, $memory)),
            RowChange::add(Table::References, TestRows::reference($store->nextId(), $other)),
        ]));

        self::assertSame(
            [$earlier->asString(), $later->asString()],
            array_map(static fn ($reference): string => $reference->id->asString(), $store->referencesOf($memory)),
        );
        self::assertSame([], $store->referencesOf(self::ref($store)));
    }

    /** @param Closure(): MemoryStore $make */
    #[DataProvider('stores')]
    public function testIdsAreNeverGivenTwice(Closure $make): void
    {
        $store = $make();

        self::assertFalse($store->nextId()->equals($store->nextId()));
    }

    /** @return array{MemoryRef, array<string, mixed>} */
    private static function addMemory(MemoryStore $store): array
    {
        $memory = self::ref($store);
        $row = TestRows::memory($memory->id);
        self::assertNull($store->record(self::action($store, 'add'), [RowChange::add(Table::Memories, $row)]));

        return [$memory, $row];
    }

    /**
     * An activity's row, started that many seconds after the start, lasting an hour.
     *
     * @param array<string, mixed> $with
     * @return array<string, mixed>
     */
    private static function activity(
        MemoryStore $store,
        DateTimeImmutable $start,
        int $seconds,
        array $with = [],
    ): array {
        return TestRows::memory($store->nextId(), Mind::Owner, [
            'kind' => 'activity',
            'properties' => ['sport' => 'cycling'],
            'happened_from' => Moment::write($start->modify("+{$seconds} seconds")),
            'happened_to' => Moment::write($start->modify('+' . ($seconds + 3600) . ' seconds')),
            ...$with,
        ]);
    }

    private static function ref(MemoryStore $store, Mind $mind = Mind::Owner): MemoryRef
    {
        return new MemoryRef($mind, $store->nextId());
    }

    private static function action(MemoryStore $store, string $reason = 'a test action', ?Id $undoes = null): Action
    {
        return new Action(
            $store->nextId(),
            Maker::Claude,
            $reason,
            'a test',
            new DateTimeImmutable('2026-12-20T14:00:00Z'),
            $undoes,
        );
    }
}
