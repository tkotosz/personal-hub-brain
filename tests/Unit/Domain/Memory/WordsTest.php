<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Memory;

use App\Domain\Memory\Words;
use PHPUnit\Framework\TestCase;

final class WordsTest extends TestCase
{
    public function testWordsAreFoldedToLowerCaseWithoutAccents(): void
    {
        self::assertSame('arvizturo tukorfurogep', Words::folded('Árvíztűrő TÜKÖRFÚRÓGÉP'));
    }

    public function testTextThatIsNoUtf8IsLoweredByteByByte(): void
    {
        self::assertSame("\xffabc", Words::folded("\xffABC"));
    }

    public function testATextIsItsWordsEachOnceInOrder(): void
    {
        self::assertSame(['vizora', '123', 'leolvasas'], Words::of(' Vízóra, 123! vízóra—leolvasás '));
        self::assertSame([], Words::of(' !! '));
    }
}
