<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Psr\Clock\ClockInterface;
use Safe\DateTimeImmutable;

/** A clock a test sets to a moment ("the time is ..."); the real time until it does. */
final class SettableClock implements ClockInterface
{
    private ?DateTimeImmutable $set = null;

    public function at(string $moment): void
    {
        $this->set = new DateTimeImmutable($moment);
    }

    public function now(): DateTimeImmutable
    {
        return $this->set ?? new DateTimeImmutable();
    }
}
