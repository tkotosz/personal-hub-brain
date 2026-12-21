<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Infrastructure\Uuid7;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** UUIDv7 (RFC 9562): the milliseconds first, then the version, the variant and random bits. */
final class Uuid7Test extends TestCase
{
    public function testItStartsWithTheMillisecondsSince1970(): void
    {
        $id = Uuid7::at(new DateTimeImmutable('2026-12-20T10:00:00.123456Z'));

        // 2026-12-20T10:00:00.123Z is 1_797_760_800_123 ms after 1970
        self::assertSame(dechex(1_797_760_800_123), ltrim(str_replace('-', '', substr($id, 0, 13)), '0'));
    }

    public function testItIsAVersion7UuidOfTheRfcVariant(): void
    {
        for ($i = 0; $i < 50; $i++) {
            $id = Uuid7::at(new DateTimeImmutable());

            self::assertMatchesRegularExpression(
                '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
                $id,
            );
        }
    }

    public function testIdsMadeLaterSortAfterAndNoTwoAreTheSame(): void
    {
        $earlier = Uuid7::at(new DateTimeImmutable('2026-12-20T10:00:00.001Z'));
        $later = Uuid7::at(new DateTimeImmutable('2026-12-20T10:00:00.002Z'));

        self::assertLessThan(0, strcmp($earlier, $later));
        self::assertNotSame(
            Uuid7::at(new DateTimeImmutable('2026-12-20T10:00:00Z')),
            Uuid7::at(new DateTimeImmutable('2026-12-20T10:00:00Z')),
        );
    }
}
