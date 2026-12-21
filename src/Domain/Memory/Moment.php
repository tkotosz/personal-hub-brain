<?php

declare(strict_types=1);

namespace App\Domain\Memory;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;

use function Safe\preg_match;

/** Points in time, written one way: UTC, with microseconds (`2026-12-20T10:00:00.000000+00:00`). */
final class Moment
{
    public const string FORMAT = 'Y-m-d\TH:i:s.uP';

    /** ISO 8601 as a request gives it: a day alone, or a day and a time with its offset (Z or ±hh:mm). */
    private const string GIVEN = '/^(\d{4}-\d{2}-\d{2})(T\d{2}:\d{2}(:\d{2}(\.\d{1,6})?)?(Z|[+-]\d{2}:\d{2}))?$/';

    private function __construct()
    {
    }

    public static function write(DateTimeImmutable $moment): string
    {
        return $moment->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT);
    }

    /** A moment as the brain keeps it (a row's column, a service's message): anything PHP reads as a date, in UTC. */
    public static function read(string $moment, string $field): DateTimeImmutable|InvalidValue
    {
        try {
            return new SafeDateTimeImmutable($moment)->setTimezone(new DateTimeZone('UTC'));
        } catch (Exception) {
            return new InvalidValue($field, 'is not a date and time');
        }
    }

    /**
     * A moment a request gives (Claude, the owner), in UTC: ISO 8601 only, a day alone being its
     * first moment in UTC. Words PHP would read as a date ("yesterday", "next monday") are refused,
     * and so is a day that doesn't exist (2026-02-30).
     */
    public static function given(string $moment, string $field): DateTimeImmutable|InvalidValue
    {
        $refused = new InvalidValue(
            $field,
            '"' . $moment . '" is not a date and time in ISO 8601: 2026-12-20T10:00:00+01:00 '
            . '(with its offset, or Z for UTC), or a day alone: 2026-12-20',
        );
        if (preg_match(self::GIVEN, $moment) !== 1) {
            return $refused;
        }
        try {
            $read = new SafeDateTimeImmutable($moment, new DateTimeZone('UTC'));
        } catch (Exception) {
            return $refused;
        }

        $day = substr($moment, 0, 10);

        return $read->format('Y-m-d') === $day ? $read->setTimezone(new DateTimeZone('UTC')) : $refused;
    }
}
