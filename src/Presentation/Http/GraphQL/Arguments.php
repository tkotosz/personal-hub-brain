<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use function Safe\json_encode;

/**
 * GraphQL's arguments read into the use cases' commands. GraphQL has checked their types
 * already; these only read them (a missing optional one is null). A JSON argument is passed on as
 * it came, for the use case to check.
 */
final class Arguments
{
    private function __construct()
    {
    }

    /** @param array<string, mixed> $args */
    public static function string(array $args, string $name): ?string
    {
        return is_string($args[$name] ?? null) ? $args[$name] : null;
    }

    /**
     * Whether the argument was given at all, null or not: a field left out stays as it is, a field
     * given as null is emptied.
     *
     * @param array<string, mixed> $args
     */
    public static function has(array $args, string $name): bool
    {
        return array_key_exists($name, $args);
    }

    /**
     * An input object, by its name (`input`); empty when it is not given.
     *
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public static function input(array $args, string $name = 'input'): array
    {
        $input = $args[$name] ?? null;
        if (!is_array($input)) {
            return [];
        }
        $named = [];
        foreach ($input as $key => $value) {
            $named[(string) $key] = $value;
        }

        return $named;
    }

    /**
     * An enum value as the domain writes it: `PART_OF` → `part_of`; null when it is not given.
     *
     * @param array<string, mixed> $args
     */
    public static function enum(array $args, string $name): ?string
    {
        $value = self::string($args, $name);

        return $value === null ? null : strtolower($value);
    }

    /**
     * A JSON argument that holds GeoJSON, as text: an object written out, text as it is; null
     * when it is not given.
     *
     * @param array<string, mixed> $args
     */
    public static function geoJson(array $args, string $name): ?string
    {
        $value = $args[$name] ?? null;

        return $value === null || is_string($value) ? $value : json_encode($value);
    }
}
