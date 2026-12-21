<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Memory;

use App\Domain\Memory\HubFile;
use App\Domain\Memory\InvalidValue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The rules of a file of the hub's files service as a memory refers to it. */
final class HubFileTest extends TestCase
{
    private const string ID = '0194A000-0000-7000-8000-000000000031';

    public function testAFileIsReferredToByItsIdAndKeepsItsPathNameMediaTypeAndSize(): void
    {
        $file = HubFile::from(self::ID, 'brain/note/m1/policy.pdf', 'policy.pdf', 'application/pdf', 48213);

        self::assertInstanceOf(HubFile::class, $file);
        self::assertSame('hub://files/0194a000-0000-7000-8000-000000000031', $file->address());
        self::assertSame(
            [
                'path' => 'brain/note/m1/policy.pdf',
                'name' => 'policy.pdf',
                'mediaType' => 'application/pdf',
                'size' => 48213,
            ],
            $file->smallCopy(),
        );
    }

    public function testTheMediaTypeAndTheSizeAreOptionalAndASizeMayBeZero(): void
    {
        self::assertInstanceOf(HubFile::class, HubFile::from(self::ID, 'a', 'a'));
        $empty = HubFile::from(self::ID, 'a', 'a', null, 0);
        self::assertInstanceOf(HubFile::class, $empty);
        self::assertSame(0, $empty->smallCopy()['size']);
    }

    /** @return iterable<string, array{string}> */
    public static function notUuids(): iterable
    {
        yield 'words' => ['file 31'];
        yield 'empty' => [''];
        yield 'a part too short' => ['0194a000-0000-7000-8000-00000000003'];
        yield 'not hexadecimal' => ['0194a000-0000-7000-8000-00000000003g'];
        yield 'no dashes' => ['0194a00000007000800000000000031'];
    }

    #[DataProvider('notUuids')]
    public function testAFileIdIsAUuid(string $id): void
    {
        self::assertEquals(new InvalidValue('file_id', 'is not a UUID'), HubFile::from($id, 'a/b', 'b'));
    }

    /** @return iterable<string, array{string}> */
    public static function notPaths(): iterable
    {
        yield 'empty' => [''];
        yield 'a leading slash' => ['/a/b'];
        yield 'a trailing slash' => ['a/b/'];
        yield 'an empty name between' => ['a//b'];
        yield 'a dot' => ['a/./b'];
        yield 'only a dot' => ['.'];
        yield 'two dots' => ['a/../b'];
        yield 'two dots first' => ['../a'];
        yield 'two dots last' => ['a/..'];
        yield 'one byte too long' => [str_repeat('a', HubFile::MAX_PATH_BYTES + 1)];
    }

    #[DataProvider('notPaths')]
    public function testAPathIsNamesJoinedBySlashes(string $path): void
    {
        $refused = HubFile::from(self::ID, $path, 'b');

        self::assertInstanceOf(InvalidValue::class, $refused);
        self::assertSame('path', $refused->field);
        self::assertStringStartsWith('is not a path: names joined by /', $refused->problem);
    }

    public function testAPathOfExactlyTheLongestLengthIsKept(): void
    {
        self::assertInstanceOf(HubFile::class, HubFile::from(self::ID, str_repeat('a', HubFile::MAX_PATH_BYTES), 'b'));
        self::assertInstanceOf(HubFile::class, HubFile::from(self::ID, 'a/...hidden/b..', 'b'));
    }

    public function testTheLengthOfAPathIsInBytes(): void
    {
        $twoBytesEach = str_repeat('é', HubFile::MAX_PATH_BYTES / 2 + 1);

        self::assertInstanceOf(InvalidValue::class, HubFile::from(self::ID, $twoBytesEach, 'b'));
    }

    public function testANameIsNotEmpty(): void
    {
        self::assertEquals(new InvalidValue('name', 'is empty'), HubFile::from(self::ID, 'a/b', ''));
        self::assertEquals(new InvalidValue('name', 'is empty'), HubFile::from(self::ID, 'a/b', '  '));
    }

    public function testAMediaTypeThatIsGivenIsNotEmpty(): void
    {
        $refused = HubFile::from(self::ID, 'a/b', 'b', ' ');

        self::assertInstanceOf(InvalidValue::class, $refused);
        self::assertSame('media_type', $refused->field);
    }

    public function testASizeIsNotNegative(): void
    {
        self::assertEquals(new InvalidValue('size', 'is negative'), HubFile::from(self::ID, 'a/b', 'b', null, -1));
    }
}
