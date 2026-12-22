<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Guidance;

use App\Domain\Guidance\Guidance;
use App\Domain\Memory\InvalidValue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Guidance read from its row and written back: every column checked. */
final class GuidanceRowTest extends TestCase
{
    private const array ROW = [
        'mind' => 'claude',
        'memory_id' => '00000000-0000-7000-8000-000000000001',
        'role' => 'skill',
        'asked_by' => 'claude',
        'asked_at' => '2026-12-20T10:00:00.000000+00:00',
        'approved' => ['name' => 'tea', 'applies_when' => 'making tea', 'why' => null, 'text' => 'Warm the pot.'],
        'approved_at' => '2026-12-20T11:00:00.000000+00:00',
    ];

    public function testARowIsReadAndWrittenBackTheSame(): void
    {
        $guidance = Guidance::fromRow(self::ROW);

        self::assertInstanceOf(Guidance::class, $guidance);
        self::assertSame(self::ROW, $guidance->toRow());
    }

    public function testOneThatWaitsHasNoCopy(): void
    {
        $row = [...self::ROW, 'approved' => null, 'approved_at' => null];
        $guidance = Guidance::fromRow($row);

        self::assertInstanceOf(Guidance::class, $guidance);
        self::assertSame($row, $guidance->toRow());
    }

    /** @return iterable<string, array{string, mixed, string}> */
    public static function bad(): iterable
    {
        yield 'mind' => ['mind', 'cat', 'mind'];
        yield 'memory' => ['memory_id', 'x', 'memory_id'];
        yield 'role' => ['role', 'law', 'role'];
        yield 'who asked' => ['asked_by', 'cat', 'asked_by'];
        yield 'when asked' => ['asked_at', 'not a date', 'asked_at'];
        yield 'when approved' => ['approved_at', 'not a date', 'approved_at'];
        yield 'a copy that is no object' => ['approved', 'x', 'approved'];
        yield 'a copy with no name' => ['approved', ['text' => 'x'], 'name'];
    }

    #[DataProvider('bad')]
    public function testAColumnThatCannotBeIsRefused(string $column, mixed $value, string $field): void
    {
        $guidance = Guidance::fromRow([...self::ROW, $column => $value]);

        self::assertInstanceOf(InvalidValue::class, $guidance);
        self::assertSame($field, $guidance->field);
    }
}
