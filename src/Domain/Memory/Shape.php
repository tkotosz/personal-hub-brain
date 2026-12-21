<?php

declare(strict_types=1);

namespace App\Domain\Memory;

use JsonException;

/**
 * An exact where: a point, a line (a track) or an area, as GeoJSON geometry in longitude and
 * latitude. Kept in one shape: coordinates rounded to 7 decimals (about a centimeter), so it reads
 * back from the database exactly as written.
 */
final readonly class Shape
{
    private const array TYPES = ['Point', 'MultiPoint', 'LineString', 'MultiLineString', 'Polygon', 'MultiPolygon'];

    private function __construct(private string $geoJson)
    {
    }

    /**
     * A geometry of that type with these coordinates, as `from()` reads it.
     *
     * @param array<mixed> $coordinates
     */
    public static function geometry(string $type, array $coordinates, string $field): self|InvalidValue
    {
        return self::from(
            json_encode(['type' => $type, 'coordinates' => $coordinates], JSON_THROW_ON_ERROR),
            $field,
        );
    }

    public static function from(string $geoJson, string $field): self|InvalidValue
    {
        try {
            $shape = json_decode($geoJson, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return new InvalidValue($field, 'is not GeoJSON');
        }
        if (!is_array($shape) || !in_array($shape['type'] ?? null, self::TYPES, true)) {
            return new InvalidValue($field, 'is not a GeoJSON geometry: ' . implode(', ', self::TYPES));
        }
        $coordinates = self::rounded($shape['coordinates'] ?? null);
        if ($coordinates === null) {
            return new InvalidValue($field, 'has coordinates that are not numbers');
        }

        return new self(json_encode(
            ['type' => $shape['type'], 'coordinates' => $coordinates],
            JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION,
        ));
    }

    public function asGeoJson(): string
    {
        return $this->geoJson;
    }

    /** @return list<mixed>|float|null the coordinates, each number rounded; null when one is not a number */
    private static function rounded(mixed $coordinates): array|float|null
    {
        if (is_int($coordinates) || is_float($coordinates)) {
            return round((float) $coordinates, 7);
        }
        if (!is_array($coordinates) || !array_is_list($coordinates) || $coordinates === []) {
            return null;
        }
        $rounded = array_map(self::rounded(...), $coordinates);

        return in_array(null, $rounded, true) ? null : $rounded;
    }
}
