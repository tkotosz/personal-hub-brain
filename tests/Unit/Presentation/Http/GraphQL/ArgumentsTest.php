<?php

declare(strict_types=1);

namespace App\Tests\Unit\Presentation\Http\GraphQL;

use App\Presentation\Http\GraphQL\Arguments;
use PHPUnit\Framework\TestCase;

/** An argument left out is told from one given as null. */
final class ArgumentsTest extends TestCase
{
    public function testAnArgumentGivenAsNullIsGiven(): void
    {
        $args = ['why' => null, 'title' => 'x'];

        self::assertTrue(Arguments::has($args, 'why'));
        self::assertNull(Arguments::string($args, 'why'));
    }

    public function testAnArgumentLeftOutIsNotGiven(): void
    {
        self::assertFalse(Arguments::has(['title' => 'x'], 'why'));
    }
}
