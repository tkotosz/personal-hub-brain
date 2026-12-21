<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\Moment;
use App\Domain\Memory\Row;
use App\Domain\Memory\Shape;

/**
 * A memory's fields as a request gives them, turned into its row's columns: a memory pointed at
 * (`owner/<id>`) into its two columns, a moment into UTC, a shape (GeoJSON text) into its one
 * GeoJSON form. Null leaves a field empty.
 */
final class MemoryFields
{
    /** The fields a request may set, and what each holds. */
    public const array FIELDS = [
        'title' => 'text', 'why' => 'text', 'applies_when' => 'text', 'origin' => 'text',
        'origin_memory' => 'memory', 'evidence' => 'text', 'happened_from' => 'moment',
        'happened_to' => 'moment', 'happened_in' => 'memory', 'happened_shape' => 'shape',
        'recorded_in' => 'memory', 'recorded_shape' => 'shape', 'properties' => 'object',
    ];

    private function __construct()
    {
    }

    /**
     * The columns for these fields; an unknown field or a value it can't hold is an InvalidValue.
     *
     * @param array<string, mixed> $fields
     * @return array<string, mixed>|InvalidValue
     */
    public static function columns(array $fields): array|InvalidValue
    {
        $columns = [];
        foreach ($fields as $field => $value) {
            $type = self::FIELDS[$field] ?? null;
            if ($type === null) {
                return new InvalidValue($field, 'is not a field that can be set: '
                    . implode(', ', array_keys(self::FIELDS)));
            }
            $set = self::column($field, $type, $value);
            if ($set instanceof InvalidValue) {
                return $set;
            }
            $columns = [...$columns, ...$set];
        }

        return $columns;
    }

    /** @return array<string, mixed>|InvalidValue */
    private static function column(string $field, string $type, mixed $value): array|InvalidValue
    {
        if ($type === 'object') {
            return is_array($value) ? [$field => $value] : new InvalidValue($field, 'is not a JSON object');
        }
        if ($value === null) {
            return $type === 'memory' ? self::memoryColumns($field, null) : [$field => null];
        }
        if (!is_string($value)) {
            return new InvalidValue($field, 'is not text');
        }

        return match ($type) {
            'memory' => self::memory($field, $value),
            'moment' => self::moment($field, $value),
            'shape' => self::shape($field, $value),
            default => [$field => $value],
        };
    }

    /** @return array<string, mixed>|InvalidValue */
    private static function memory(string $field, string $value): array|InvalidValue
    {
        $ref = MemoryRef::from($value, $field);

        return $ref instanceof InvalidValue ? $ref : self::memoryColumns($field, $ref);
    }

    /** @return array<string, mixed>|InvalidValue */
    private static function moment(string $field, string $value): array|InvalidValue
    {
        $moment = Moment::given($value, $field);

        return $moment instanceof InvalidValue ? $moment : [$field => Moment::write($moment)];
    }

    /** @return array<string, mixed>|InvalidValue */
    private static function shape(string $field, string $value): array|InvalidValue
    {
        $shape = Shape::from($value, $field);

        return $shape instanceof InvalidValue ? $shape : [$field => $shape->asGeoJson()];
    }

    /** @return array<string, string|null> */
    private static function memoryColumns(string $field, ?MemoryRef $ref): array
    {
        return Row::memoryColumns($field === 'origin_memory' ? 'origin' : $field, $ref);
    }
}
