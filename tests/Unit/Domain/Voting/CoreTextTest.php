<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Voting;

use App\Domain\Memory\Memory;
use App\Domain\Memory\Mind;
use App\Domain\Memory\Note;
use App\Domain\Voting\CoreText;
use App\Tests\Support\TestRows;
use PHPUnit\Framework\TestCase;

final class CoreTextTest extends TestCase
{
    public function testATitleAlone(): void
    {
        $text = self::text(null, []);

        self::assertSame(['Tea', null, null, false], [$text->title, $text->appliesWhen, $text->text, $text->isCut]);
        self::assertSame(3, $text->length());
    }

    public function testTheLongestThatIsNotCut(): void
    {
        $text = self::text(str_repeat('é', 200), [str_repeat('á', 249), str_repeat('ű', 249)]);

        self::assertSame(str_repeat('é', 200), $text->appliesWhen);
        self::assertSame(str_repeat('á', 249) . "\n\n" . str_repeat('ű', 249), $text->text);
        self::assertFalse($text->isCut);
        self::assertSame(703, $text->length());
    }

    public function testNotesTooLongAreCut(): void
    {
        $text = self::text('at tea time', [str_repeat('á', 501)]);

        self::assertSame(str_repeat('á', 499) . '…', $text->text);
        self::assertSame('at tea time', $text->appliesWhen);
        self::assertTrue($text->isCut);
    }

    public function testWhenItAppliesTooLongIsCut(): void
    {
        $text = self::text(str_repeat('é', 201), ['Warm the pot.']);

        self::assertSame(str_repeat('é', 199) . '…', $text->appliesWhen);
        self::assertSame('Warm the pot.', $text->text);
        self::assertTrue($text->isCut);
    }

    /** @param list<string> $notes */
    private static function text(?string $when, array $notes): CoreText
    {
        $id = TestRows::id('00000000-0000-7000-8000-000000000001');
        $memory = Memory::fromRow(TestRows::memory($id, Mind::Claude, ['title' => 'Tea', 'applies_when' => $when]));
        self::assertInstanceOf(Memory::class, $memory);

        return CoreText::of($memory, array_map(static function (string $text) use ($id, $memory): Note {
            $note = Note::fromRow(TestRows::note($id, $memory->ref, ['text' => $text]));
            self::assertInstanceOf(Note::class, $note);

            return $note;
        }, $notes));
    }
}
