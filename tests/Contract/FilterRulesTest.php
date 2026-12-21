<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\ChangeLog\Action;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\Table;
use App\Domain\Intake\FilterRule;
use App\Domain\Intake\FilterRules;
use App\Domain\Memory\Id;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryStore;
use App\Infrastructure\Memory\InMemoryFilterRules;
use App\Infrastructure\Memory\InMemoryMemoryStore;
use App\Infrastructure\Postgres\PostgresFilterRules;
use App\Infrastructure\Postgres\PostgresRows;
use App\Tests\Support\TestDatabase;
use Closure;
use LogicException;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;

/**
 * Both filter rule stores behave the same: the in-memory one the application tests use, and
 * PostgreSQL (migrations/007-filter-rules.sql). The rules are written as actions of the memory
 * store (the change log follows them), so the cases record and undo through it. PostgreSQL runs
 * when `TEST_DATABASE_URL` is set (`make test` sets it), in a schema of its own.
 *
 * @phpstan-type Made array{MemoryStore, FilterRules}
 */
final class FilterRulesTest extends TestCase
{
    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): Made}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static function (): array {
            $store = new InMemoryMemoryStore();

            return [$store, new InMemoryFilterRules($store)];
        }];
        yield 'PostgreSQL' => [static function (): array {
            $pdo = self::$pdo = TestDatabase::migrated();

            return [TestDatabase::store($pdo), new PostgresFilterRules(new PostgresRows($pdo))];
        }];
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
    public function testARuleIsReadBackExactlyAsItWasRecorded(Closure $make): void
    {
        [$store, $rules] = $make();
        $mail = self::rule(1, 'mail', 'mail', '@Example.com', 'Receipt', true, '2026-12-20T08:00:00.123456+00:00');
        $topic = self::rule(2, 'recipes', 'topic', null, null, false, '2026-12-20T08:00:00+00:00', Maker::Claude);

        self::record($store, 10, $mail, $topic);

        self::assertEquals([$topic, $mail], $rules->all());
        self::assertEquals($mail, $rules->byId($mail->id));
        self::assertEquals($topic, $rules->byId($topic->id));
        self::assertNull($rules->byId(self::id(3)));
    }

    /** @param Closure(): Made $make */
    #[DataProvider('stores')]
    public function testTheRulesComeOldestFirstThenById(Closure $make): void
    {
        [$store, $rules] = $make();
        $later = self::rule(1, 'mail', 'mail', 'a@example.com', null, true, '2026-12-20T09:00:00+00:00');
        $firstOfTwo = self::rule(2, 'mail', 'mail', 'b@example.com', null, true, '2026-12-20T08:00:00+00:00');
        $secondOfTwo = self::rule(3, 'mail', 'mail', 'c@example.com', null, true, '2026-12-20T08:00:00+00:00');

        self::record($store, 10, $secondOfTwo, $later, $firstOfTwo);

        self::assertSame(
            [$firstOfTwo->id->asString(), $secondOfTwo->id->asString(), $later->id->asString()],
            array_map(static fn (FilterRule $rule): string => $rule->id->asString(), $rules->all()),
        );
    }

    /** @param Closure(): Made $make */
    #[DataProvider('stores')]
    public function testARemovedRuleIsGoneAndItsUndoBringsItBackAsItWas(Closure $make): void
    {
        [$store, $rules] = $make();
        $rule = self::rule(1, 'mail', 'mail', 'a@example.com', 'Offer', false, '2026-12-20T08:00:00.5+00:00');
        self::record($store, 10, $rule);

        $removal = RowChange::remove(Table::FilterRules, $rule->toRow());
        self::assertNull($store->record(self::action(11), [$removal]));
        self::assertSame([], $rules->all());

        self::assertNull($store->record(self::action(12), [$removal->reversed()]));
        self::assertEquals([$rule], $rules->all());
    }

    /** @param Closure(): Made $make */
    #[DataProvider('stores')]
    public function testAChangeIsRefusedWhenTheRuleIsNotAsItExpects(Closure $make): void
    {
        [$store, $rules] = $make();
        $rule = self::rule(1, 'mail', 'mail', 'a@example.com', null, true, '2026-12-20T08:00:00+00:00');

        $changed = $store->record(self::action(10), [RowChange::remove(Table::FilterRules, $rule->toRow())]);

        self::assertNotNull($changed);
        self::assertSame([], $rules->all());
    }

    /** What only the database holds: one rule of each service, kind, sender and subject; no write outside an action. */
    public function testTheDatabaseRefusesWhatTheActionsCheckingMissed(): void
    {
        $pdo = self::$pdo = TestDatabase::migrated();
        $store = TestDatabase::store($pdo);
        $rule = self::rule(1, 'mail', 'mail', 'a@example.com', null, true, '2026-12-20T08:00:00+00:00');
        self::record($store, 10, $rule);
        $same = self::rule(2, 'mail', 'mail', 'a@example.com', null, false, '2026-12-20T09:00:00+00:00');

        try {
            self::record($store, 11, $same);
            self::fail('The same rule twice was kept');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('filter_rules_same', $e->getPrevious()?->getMessage() ?? '');
        }
        try {
            $pdo->exec(
                'INSERT INTO filter_rules (mind, id, service, kind, sender, keep, reason, made_by, made_at)'
                . " VALUES ('owner', '{$same->id->asString()}', 'mail', 'mail', 'b@example.com', true, 'r',"
                . " 'owner', now())",
            );
            self::fail('A rule was written outside an action');
        } catch (PDOException $e) {
            self::assertStringContainsString('outside an action', $e->getMessage());
        }
    }

    private static function record(MemoryStore $store, int $action, FilterRule ...$rules): void
    {
        $changes = array_map(
            static fn (FilterRule $rule): RowChange => RowChange::add(Table::FilterRules, $rule->toRow()),
            array_values($rules),
        );
        self::assertNotEmpty($changes);
        self::assertNull($store->record(self::action($action), $changes));
    }

    private static function action(int $n): Action
    {
        $at = new DateTimeImmutable('2026-12-21T08:00:00+00:00');

        return new Action(self::id(1000 + $n), Maker::Owner, 'a test', null, $at, null);
    }

    private static function rule(
        int $n,
        string $service,
        string $kind,
        ?string $sender,
        ?string $subject,
        bool $keep,
        string $at,
        Maker $by = Maker::Owner,
    ): FilterRule {
        $rule = FilterRule::fromRow([
            'mind' => 'owner',
            'id' => self::id($n)->asString(),
            'service' => $service,
            'kind' => $kind,
            'sender' => $sender,
            'subject' => $subject,
            'keep' => $keep,
            'reason' => "a reason for rule {$n}",
            'made_by' => $by->value,
            'made_at' => $at,
        ]);

        return $rule instanceof InvalidValue ? throw new LogicException("{$rule->field} {$rule->problem}") : $rule;
    }

    private static function id(int $n): Id
    {
        $id = Id::from(sprintf('00000000-0000-7000-9000-%012d', $n));

        return $id instanceof Id ? $id : throw new LogicException('no id');
    }
}
