<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Meaning\Vector;
use RuntimeException;

/** Vectors a test points where it wants: along an axis, or leaning from one toward another. */
final class TestVectors
{
    public const int DIMENSIONS = 768;

    private function __construct()
    {
    }

    /** The vector along one axis; two on different axes are unrelated (distance 1). */
    public static function along(int $axis): Vector
    {
        return self::between($axis, $axis + 1, 0.0);
    }

    /**
     * The vector along `$axis` leaning toward `$other` by `$lean`: its distance to `along($axis)` is
     * 1 − 1 / √(1 + lean²), so 0.5 is about 0.106 and 1.0 about 0.293.
     */
    public static function between(int $axis, int $other, float $lean): Vector
    {
        $values = array_fill(0, self::DIMENSIONS, 0.0);
        $values[$axis] = 1.0;
        $values[$other] += $lean;
        $vector = Vector::from(array_values($values));

        return $vector instanceof Vector ? $vector : throw new RuntimeException('The test vector is none');
    }
}
