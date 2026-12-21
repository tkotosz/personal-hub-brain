<?php

declare(strict_types=1);

namespace App\Domain\ChangeLog;

use App\Domain\Memory\Id;
use App\Domain\Memory\Mind;
use LogicException;

/** Which row: its table, its mind and its id. */
final readonly class RowKey
{
    public function __construct(public Table $table, public Mind $mind, public Id $id)
    {
    }

    /**
     * The key of a row as the change log keeps it (its `mind` and `id` columns).
     *
     * @param array<string, mixed> $row
     */
    public static function of(Table $table, array $row): self
    {
        $mind = Mind::tryFrom(is_string($row['mind'] ?? null) ? $row['mind'] : '');
        $id = Id::from(is_string($row['id'] ?? null) ? $row['id'] : '');

        return $mind !== null && $id instanceof Id
            ? new self($table, $mind, $id)
            : throw new LogicException("A {$table->value} row without its mind and id");
    }

    public function asString(): string
    {
        return "{$this->table->value}/{$this->mind->value}/{$this->id->asString()}";
    }

    public function equals(self $other): bool
    {
        return $this->asString() === $other->asString();
    }
}
