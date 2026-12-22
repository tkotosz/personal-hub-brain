<?php

declare(strict_types=1);

namespace App\Domain\ChangeLog;

use App\Domain\Memory\Json;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Mind;

/**
 * One row changed: before (none for a row added) and after (none for a row removed). A store
 * makes the change only while the row is still as `before` says.
 */
final readonly class RowChange
{
    /** The columns that name a mind: the row's own, and those of the memories it points at. */
    private const array MINDS = ['mind', 'to_mind', 'origin_mind', 'happened_in_mind', 'recorded_in_mind'];

    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     */
    private function __construct(public RowKey $key, public ?array $before, public ?array $after)
    {
    }

    /** @param array<string, mixed> $row */
    public static function add(Table $table, array $row): self
    {
        return new self(RowKey::of($table, $row), null, $row);
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     */
    public static function update(Table $table, array $before, array $after): self
    {
        return new self(RowKey::of($table, $before), $before, $after);
    }

    /** @param array<string, mixed> $before */
    public static function remove(Table $table, array $before): self
    {
        return new self(RowKey::of($table, $before), $before, null);
    }

    /**
     * A change as the change log read it back.
     *
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     */
    public static function recorded(RowKey $key, ?array $before, ?array $after): self
    {
        return new self($key, $before, $after);
    }

    /** The change that takes it back: after becomes before. */
    public function reversed(): self
    {
        return new self($this->key, $this->after, $this->before);
    }

    /**
     * Whether the row is still as this change expects: as `before` says, or not there for a row
     * added. Compared in one shape (keys sorted), as a store reads rows back in its own order.
     *
     * @param array<string, mixed>|null $current
     */
    public function expects(?array $current): bool
    {
        return Json::canonical($current) === Json::canonical($this->before);
    }

    /** Whether every mind its row is in or points into, before and after, is one this maker reaches. */
    public function isWithinReachOf(Maker $maker): bool
    {
        foreach ([$this->before, $this->after] as $row) {
            foreach (self::MINDS as $column) {
                $mind = Mind::tryFrom(is_string($row[$column] ?? null) ? $row[$column] : '');
                if ($mind !== null && !$maker->reaches($mind)) {
                    return false;
                }
            }
        }

        return true;
    }

    public function removesAMemory(): bool
    {
        return $this->key->table === Table::Memories && $this->after === null;
    }
}
