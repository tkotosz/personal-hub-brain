<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Intake;

use App\Domain\Intake\FilterRule;
use App\Domain\Memory\InvalidValue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The edges of a filter rule's row: what it reads, what it refuses, and that it writes what it read. */
final class FilterRuleRowTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function row(): array
    {
        return [
            'mind' => 'owner',
            'id' => '00000000-0000-7000-9000-000000000001',
            'service' => 'mail',
            'kind' => 'mail',
            'sender' => 'ada@example.com',
            'subject' => 'Receipt',
            'keep' => true,
            'reason' => 'Receipts matter',
            'made_by' => 'claude',
            'made_at' => '2026-12-20T08:00:00.250000+00:00',
        ];
    }

    public function testARowIsWrittenAsItWasRead(): void
    {
        $rule = FilterRule::fromRow(self::row());

        self::assertInstanceOf(FilterRule::class, $rule);
        self::assertSame(self::row(), $rule->toRow());
    }

    public function testASenderIsKeptInLowerCaseAndAHostWithItsAt(): void
    {
        $address = FilterRule::fromRow([...self::row(), 'sender' => ' Ada@Example.COM ']);
        $host = FilterRule::fromRow([...self::row(), 'sender' => 'Example.com']);

        self::assertInstanceOf(FilterRule::class, $address);
        self::assertInstanceOf(FilterRule::class, $host);
        self::assertSame('ada@example.com', $address->toRow()['sender']);
        self::assertSame('@example.com', $host->toRow()['sender']);
    }

    public function testAMailRuleMayHaveASubjectOnlyOrASenderOnly(): void
    {
        self::assertInstanceOf(FilterRule::class, FilterRule::fromRow([...self::row(), 'sender' => null]));
        self::assertInstanceOf(FilterRule::class, FilterRule::fromRow([...self::row(), 'subject' => null]));
    }

    public function testARuleOfAnotherKindMayNarrowByNothing(): void
    {
        $rule = FilterRule::fromRow([
            ...self::row(),
            'service' => 'recipes',
            'kind' => 'topic',
            'sender' => null,
            'subject' => null,
        ]);

        self::assertInstanceOf(FilterRule::class, $rule);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function refusals(): iterable
    {
        yield 'a mail rule narrowing by nothing' => [['sender' => null, 'subject' => null], 'sender'];
        yield 'an empty subject' => [['subject' => '  '], 'subject'];
        yield 'a subject of 201 characters' => [['subject' => str_repeat('a', 201)], 'subject'];
        yield 'an empty reason' => [['reason' => ' '], 'reason'];
        yield 'a reason of 201 characters' => [['reason' => str_repeat('é', 201)], 'reason'];
        yield 'a sender that is no address or host' => [['sender' => 'kh'], 'sender'];
        yield 'a service in capitals' => [['service' => 'Mail'], 'service'];
        yield 'a kind that does not exist' => [['kind' => 'photo'], 'kind'];
        yield 'a decision that is not true or false' => [['keep' => 'yes'], 'keep'];
        yield 'a rule of Claude\'s mind' => [['mind' => 'claude'], 'mind'];
        yield 'a maker that does not exist' => [['made_by' => 'the cat'], 'made_by'];
        yield 'a moment that is none' => [['made_at' => 'sometime'], 'made_at'];
        yield 'an id that is no UUID' => [['id' => 'abc'], 'id'];
    }

    /** @param array<string, mixed> $with */
    #[DataProvider('refusals')]
    public function testARowNotRightIsRefusedNamingTheColumn(array $with, string $field): void
    {
        $rule = FilterRule::fromRow([...self::row(), ...$with]);

        self::assertInstanceOf(InvalidValue::class, $rule);
        self::assertSame($field, $rule->field);
    }

    public function testTwoRulesAreTheSameWhenOnlyTheirDecisionReasonOrMakerDiffer(): void
    {
        $one = FilterRule::fromRow(self::row());
        $other = FilterRule::fromRow([
            ...self::row(),
            'subject' => 'RECEIPT',
            'keep' => false,
            'reason' => 'Another',
            'made_by' => 'owner',
            'id' => '00000000-0000-7000-9000-000000000002',
        ]);
        $another = FilterRule::fromRow([...self::row(), 'subject' => 'Offer']);

        self::assertInstanceOf(FilterRule::class, $one);
        self::assertInstanceOf(FilterRule::class, $other);
        self::assertInstanceOf(FilterRule::class, $another);
        self::assertTrue($one->isSameAs($other));
        self::assertFalse($one->isSameAs($another));
    }

    public function testARuleDescribesItself(): void
    {
        $rule = FilterRule::fromRow([...self::row(), 'keep' => false]);

        self::assertInstanceOf(FilterRule::class, $rule);
        self::assertSame('forget mail from ada@example.com with "Receipt" in the subject', $rule->describe());
    }
}
