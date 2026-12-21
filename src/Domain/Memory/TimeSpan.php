<?php

declare(strict_types=1);

namespace App\Domain\Memory;

use DateTimeImmutable;

/** When something happened: a span from one moment to another, or a single moment (from = to). */
final readonly class TimeSpan
{
    private function __construct(public DateTimeImmutable $from, public DateTimeImmutable $to)
    {
    }

    public static function between(DateTimeImmutable $from, DateTimeImmutable $to): self|InvalidValue
    {
        return $to < $from ? new InvalidValue('happened_to', 'is before happened_from') : new self($from, $to);
    }

    public static function at(DateTimeImmutable $moment): self
    {
        return new self($moment, $moment);
    }
}
