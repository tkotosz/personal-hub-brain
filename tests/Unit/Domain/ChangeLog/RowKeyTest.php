<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\ChangeLog;

use App\Domain\ChangeLog\RowKey;
use App\Domain\ChangeLog\Table;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RowKeyTest extends TestCase
{
    public function testARowsKeyIsItsTableMindAndId(): void
    {
        $key = RowKey::of(Table::Notes, ['mind' => 'claude', 'id' => '00000000-0000-7000-8000-000000000001']);

        self::assertSame('memory_notes/claude/00000000-0000-7000-8000-000000000001', $key->asString());
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function rowsWithoutAKey(): iterable
    {
        yield 'no mind' => [['id' => '00000000-0000-7000-8000-000000000001']];
        yield 'no id' => [['mind' => 'owner']];
    }

    /** @param array<string, mixed> $row */
    #[DataProvider('rowsWithoutAKey')]
    public function testARowWithoutItsMindAndIdIsAMistake(array $row): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('A memories row without its mind and id');
        RowKey::of(Table::Memories, $row);
    }
}
