<?php

declare(strict_types=1);

namespace App\Domain\Memory;

use DateTimeImmutable;

/**
 * Reading a row: a table's row as the change log keeps it (column → value), each value checked as
 * it is read. A value that isn't what the column holds is an InvalidValue naming the column.
 */
final class Row
{
    private function __construct()
    {
    }

    /** @param array<string, mixed> $row */
    public static function text(array $row, string $column): string|InvalidValue
    {
        $value = $row[$column] ?? null;

        return is_string($value) ? $value : new InvalidValue($column, 'is missing');
    }

    /** @param array<string, mixed> $row */
    public static function optionalText(array $row, string $column): string|InvalidValue|null
    {
        $value = $row[$column] ?? null;

        return $value === null || is_string($value) ? $value : new InvalidValue($column, 'is not text');
    }

    /** @param array<string, mixed> $row */
    public static function mind(array $row, string $column): Mind|InvalidValue
    {
        $mind = Mind::tryFrom(is_string($row[$column] ?? null) ? $row[$column] : '');

        return $mind ?? new InvalidValue($column, 'is not a mind: owner, claude, chatgpt, gemini or muse');
    }

    /** @param array<string, mixed> $row */
    public static function id(array $row, string $column): Id|InvalidValue
    {
        $id = self::text($row, $column);

        return $id instanceof InvalidValue ? $id : Id::from($id, $column);
    }

    /**
     * The memory two columns point at together (`<name>_mind`, `<name>_id`); null when both are.
     *
     * @param array<string, mixed> $row
     */
    public static function memory(array $row, string $name): MemoryRef|InvalidValue|null
    {
        if (($row["{$name}_mind"] ?? null) === null && ($row["{$name}_id"] ?? null) === null) {
            return null;
        }
        $mind = self::mind($row, "{$name}_mind");
        $id = self::id($row, "{$name}_id");
        if ($mind instanceof InvalidValue) {
            return $mind;
        }

        return $id instanceof InvalidValue ? $id : new MemoryRef($mind, $id);
    }

    /** @param array<string, mixed> $row */
    public static function maker(array $row, string $column): Maker|InvalidValue
    {
        $maker = Maker::tryFrom(is_string($row[$column] ?? null) ? $row[$column] : '');

        return $maker
            ?? new InvalidValue($column, 'is not a maker: owner, claude, chatgpt, gemini, muse, automations or system');
    }

    /** @param array<string, mixed> $row */
    public static function moment(array $row, string $column): DateTimeImmutable|InvalidValue
    {
        $moment = self::text($row, $column);

        return $moment instanceof InvalidValue ? $moment : Moment::read($moment, $column);
    }

    /** @param array<string, mixed> $row */
    public static function optionalMoment(array $row, string $column): DateTimeImmutable|InvalidValue|null
    {
        return ($row[$column] ?? null) === null ? null : self::moment($row, $column);
    }

    /** @param array<string, mixed> $row */
    public static function optionalShape(array $row, string $column): Shape|InvalidValue|null
    {
        $shape = self::optionalText($row, $column);

        return is_string($shape) ? Shape::from($shape, $column) : $shape;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>|InvalidValue
     */
    public static function object(array $row, string $column): array|InvalidValue
    {
        $value = $row[$column] ?? null;

        return is_array($value) && ($value === [] || !array_is_list($value))
            ? Json::object($value)
            : new InvalidValue($column, 'is not a JSON object');
    }

    /**
     * A memory written as its two columns (`<name>_mind`, `<name>_id`), both null for none.
     *
     * @return array<string, string|null>
     */
    public static function memoryColumns(string $name, ?MemoryRef $memory): array
    {
        return ["{$name}_mind" => $memory?->mind->value, "{$name}_id" => $memory?->id->asString()];
    }
}
