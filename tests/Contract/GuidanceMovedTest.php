<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\ChangeLog\Action;
use App\Domain\ChangeLog\RecordedAction;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\RowKey;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\Id;
use App\Domain\Memory\Json;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\Mind;
use App\Infrastructure\Postgres\PostgresActionHistory;
use App\Infrastructure\Postgres\PostgresGuidanceBook;
use App\Infrastructure\Postgres\PostgresMemoryStore;
use App\Tests\Support\TestDatabase;
use App\Tests\Support\TestRows;
use LogicException;
use PDO;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/**
 * Migration 013 on a brain that has guidance: the rules and skills in Claude's mind move to the
 * owner's with all they have, as one action of the change log whose rows are as the store reads them.
 */
final class GuidanceMovedTest extends TestCase
{
    private ?PDO $pdo = null;

    protected function tearDown(): void
    {
        if ($this->pdo !== null) {
            TestDatabase::drop($this->pdo);
        }
    }

    public function testTheGuidanceMovesWithAllItHasAsOneActionThatCanBeUndone(): void
    {
        $pdo = $this->pdo = TestDatabase::migrated(until: '012-bookmarks');
        $store = TestDatabase::store($pdo);
        $rule = new MemoryRef(Mind::Claude, self::id(1));
        $kept = new MemoryRef(Mind::Claude, self::id(2));
        $owners = new MemoryRef(Mind::Owner, self::id(3));
        $placeless = ['happened_shape' => null, 'recorded_shape' => null];
        $rows = [
            [Table::Memories, TestRows::memory($rule->id, Mind::Claude, [...$placeless, 'title' => 'Tea, always'])],
            [Table::Memories, TestRows::memory($kept->id, Mind::Claude, [
                ...$placeless,
                'title' => 'Tea is at four',
            ])],
            [Table::Memories, TestRows::memory($owners->id, with: [
                ...$placeless,
                'origin_mind' => 'claude',
                'origin_id' => $rule->id->asString(),
            ])],
            [Table::Notes, TestRows::note(self::id(11), $rule)],
            [Table::Notes, TestRows::note(self::id(12), $kept)],
            [Table::Aliases, TestRows::alias(self::id(13), $rule)],
            [Table::References, TestRows::reference(self::id(14), $rule)],
            [Table::Links, TestRows::link(self::id(15), $rule, $kept)],
            [Table::Links, TestRows::link(self::id(16), $owners, $rule)],
        ];
        $changes = array_map(static fn (array $row): RowChange => RowChange::add($row[0], $row[1]), $rows);
        self::assertNull($store->record(self::action(100), $changes));
        $pdo->exec("INSERT INTO guidance (mind, memory_id, role, asked_by, asked_at)
            VALUES ('claude', '{$rule->id->asString()}', 'rule', 'claude', '2026-12-20T10:00:00Z')");

        TestDatabase::migrate($pdo);

        $moved = new MemoryRef(Mind::Owner, $rule->id);
        self::assertNull($store->memory($rule));
        self::assertSame('Tea, always', $store->memory($moved)?->title);
        self::assertCount(1, $store->notesOf($moved));
        self::assertCount(1, $store->aliasesOf($moved));
        self::assertCount(1, $store->referencesOf($moved));
        self::assertEquals($moved, $store->link(Mind::Owner, self::id(15))?->from);
        self::assertEquals($moved, $store->link(Mind::Owner, self::id(16))?->to);
        self::assertEquals($moved, $store->memory($owners)?->origin->memory);
        self::assertSame('Tea is at four', $store->memory($kept)?->title);
        self::assertCount(1, $store->notesOf($kept));
        self::assertNotNull(new PostgresGuidanceBook($pdo)->of($moved));

        $action = self::latest($pdo, $store);
        self::assertSame(Maker::System, $action->action->actor);
        // five rows left the one mind and came to the other, two that point there changed
        self::assertCount(12, $action->changes);
        foreach ($action->changes as $change) {
            self::assertSame(
                Json::canonical($change->after),
                Json::canonical(self::now($store, $change->key)),
                "the log has {$change->key->asString()} as the store reads it",
            );
        }
        $undone = array_reverse(array_map(static fn (RowChange $c): RowChange => $c->reversed(), $action->changes));
        $pdo->exec('DELETE FROM guidance');
        self::assertNull($store->record(self::action(200), $undone));
        foreach ($rows as [$table, $row]) {
            self::assertSame($row, self::now($store, RowKey::of($table, $row)));
        }
    }

    public function testABrainWithoutGuidanceRecordsNothing(): void
    {
        $pdo = $this->pdo = TestDatabase::migrated();

        self::assertSame(0, new PostgresActionHistory($pdo)->page(Maker::Owner, 1, null)->total);
    }

    private static function latest(PDO $pdo, PostgresMemoryStore $store): RecordedAction
    {
        $latest = new PostgresActionHistory($pdo)->page(Maker::Owner, 1, null)->actions[0] ?? null;

        return ($latest === null ? null : $store->recorded($latest->action->id))
            ?? throw new LogicException('Nothing recorded');
    }

    /** @return array<string, mixed>|null */
    private static function now(PostgresMemoryStore $store, RowKey $key): ?array
    {
        return match ($key->table) {
            Table::Memories => $store->memory(new MemoryRef($key->mind, $key->id))?->toRow(),
            Table::Notes => $store->note($key->mind, $key->id)?->toRow(),
            Table::References => $store->reference($key->mind, $key->id)?->toRow(),
            Table::Aliases => $store->alias($key->mind, $key->id)?->toRow(),
            Table::Links => $store->link($key->mind, $key->id)?->toRow(),
            Table::FilterRules => null,
        };
    }

    private static function action(int $n): Action
    {
        return new Action(self::id($n), Maker::Owner, 'a test', null, new DateTimeImmutable('2026-12-21'), null);
    }

    private static function id(int $n): Id
    {
        $id = Id::from(sprintf('00000000-0000-7000-9000-%012d', $n));

        return $id instanceof Id ? $id : throw new LogicException('no id');
    }
}
