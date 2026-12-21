<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Memory;

use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Moment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Moments a request gives: ISO 8601 only, kept in UTC. */
final class MomentTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function given(): iterable
    {
        yield 'a day alone' => ['2026-12-20', '2026-12-20T00:00:00.000000+00:00'];
        yield 'UTC' => ['2026-12-20T10:00:00Z', '2026-12-20T10:00:00.000000+00:00'];
        yield 'without seconds' => ['2026-12-20T10:00Z', '2026-12-20T10:00:00.000000+00:00'];
        yield 'microseconds' => ['2026-12-20T10:00:00.123456Z', '2026-12-20T10:00:00.123456+00:00'];
        yield 'an offset' => ['2026-12-20T00:30:00+01:00', '2026-12-19T23:30:00.000000+00:00'];
        yield 'a leap day' => ['2028-02-29', '2028-02-29T00:00:00.000000+00:00'];
    }

    #[DataProvider('given')]
    public function testAMomentGivenInIso8601IsKeptInUtc(string $given, string $kept): void
    {
        $moment = Moment::given($given, 'happened_from');

        self::assertNotInstanceOf(InvalidValue::class, $moment);
        self::assertSame($kept, Moment::write($moment));
    }

    /** @return iterable<string, array{string}> */
    public static function notGiven(): iterable
    {
        yield 'words' => ['yesterday'];
        yield 'words with a time' => ['tomorrow 10:00'];
        yield 'no offset' => ['2026-12-20T10:00:00'];
        yield 'a space for the T' => ['2026-12-20 10:00:00Z'];
        yield 'a day that does not exist' => ['2026-02-30'];
        yield 'an hour that does not exist' => ['2026-12-20T25:00:00Z'];
        yield 'empty' => [''];
        yield 'more after it' => ['2026-12-20T10:00:00Z and then'];
    }

    #[DataProvider('notGiven')]
    public function testAnythingElseIsRefusedSayingWhatWasGiven(string $given): void
    {
        self::assertEquals(
            new InvalidValue(
                'happened_from',
                '"' . $given . '" is not a date and time in ISO 8601: 2026-12-20T10:00:00+01:00 '
                . '(with its offset, or Z for UTC), or a day alone: 2026-12-20',
            ),
            Moment::given($given, 'happened_from'),
        );
    }
}
