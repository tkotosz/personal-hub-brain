<?php

declare(strict_types=1);

namespace App\Domain\Meaning;

use App\Domain\Memory\Kind;

/**
 * What a memory's vector is made of: its title, aliases, notes and evidence (the text search by
 * words uses; a mail's body after the notes), and, for a kind that has them, a few plain words
 * from its properties (an activity's sport: "road_biking" is "road biking"), so a question by sport
 * finds the rides. The hash of that text tells whether the vector must be made again: a memory
 * without evidence makes the same text as before evidence was taken.
 */
final class MeaningText
{
    private function __construct()
    {
    }

    /**
     * @param list<string> $aliases
     * @param array<string, mixed> $properties
     */
    public static function of(
        Kind $kind,
        string $title,
        array $aliases,
        string $notes,
        array $properties,
        string $evidence,
    ): string {
        $parts = [$title, ...$aliases, ...self::propertyWords($kind, $properties), $notes, $evidence];

        return implode("\n", array_filter(
            array_map(trim(...), $parts),
            static fn (string $part): bool => $part !== '',
        ));
    }

    public static function hash(string $text): string
    {
        return hash('sha256', $text);
    }

    /**
     * @param array<string, mixed> $properties
     * @return list<string>
     */
    private static function propertyWords(Kind $kind, array $properties): array
    {
        $sport = $properties['sport'] ?? null;

        return $kind === Kind::Activity && is_string($sport) ? [str_replace('_', ' ', $sport)] : [];
    }
}
