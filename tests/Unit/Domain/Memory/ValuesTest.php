<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Memory;

use App\Domain\Memory\Id;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Json;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\Mind;
use App\Domain\Memory\Origin;
use App\Domain\Memory\Shape;
use App\Domain\Memory\TimeSpan;
use App\Tests\Support\TestRows;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** The memory store's small values: ids, refs, JSON's one shape, shapes, origins, spans. */
final class ValuesTest extends TestCase
{
    public function testAnIdIsAUuidKeptInLowerCase(): void
    {
        self::assertSame(
            '0193f4a2-7b3c-7d1e-8f00-0123456789ab',
            TestRows::id('0193F4A2-7B3C-7D1E-8F00-0123456789AB')->asString(),
        );
    }

    /** @return iterable<string, array{string}> */
    public static function notUuids(): iterable
    {
        yield 'empty' => [''];
        yield 'too short' => ['0193f4a2-7b3c-7d1e-8f00-0123456789a'];
        yield 'parts of other lengths' => ['0193f4a27-b3c-7d1e-8f00-0123456789ab'];
        yield 'not hexadecimal' => ['0193f4a2-7b3c-7d1e-8f00-0123456789ag'];
    }

    #[DataProvider('notUuids')]
    public function testSomethingElseIsNoId(string $id): void
    {
        self::assertEquals(new InvalidValue('action', 'is not a UUID'), Id::from($id, 'action'));
    }

    public function testAMemoryRefIsItsMindAndItsId(): void
    {
        $ref = MemoryRef::from('claude/0193f4a2-7b3c-7d1e-8f00-0123456789ab');

        self::assertEquals(new MemoryRef(Mind::Claude, TestRows::id('0193f4a2-7b3c-7d1e-8f00-0123456789ab')), $ref);
        self::assertSame(
            'claude/0193f4a2-7b3c-7d1e-8f00-0123456789ab',
            $ref instanceof MemoryRef ? $ref->asString() : '',
        );
    }

    /** @return iterable<string, array{string, InvalidValue}> */
    public static function notMemoryRefs(): iterable
    {
        $notAMemory = new InvalidValue('to', 'is not a memory: mind/id, as owner/<id>');
        yield 'no mind' => ['0193f4a2-7b3c-7d1e-8f00-0123456789ab', $notAMemory];
        yield 'an unknown mind' => ['someone/0193f4a2-7b3c-7d1e-8f00-0123456789ab', $notAMemory];
        yield 'a known mind and more' => ['owner/0193f4a2-7b3c-7d1e-8f00-0123456789ab/x', $notAMemory];
        yield 'no id' => ['owner/', new InvalidValue('to', 'is not a UUID')];
    }

    #[DataProvider('notMemoryRefs')]
    public function testSomethingElseIsNoMemoryRef(string $ref, InvalidValue $refusal): void
    {
        self::assertEquals($refusal, MemoryRef::from($ref, 'to'));
    }

    public function testJsonObjectsKeepTheirKeysSortedAtEveryDepthAndListsTheirOrder(): void
    {
        self::assertSame(
            // sorted as text: "10" before "a"
            ['10' => 'x', 'a' => [3, 1, ['y' => 1, 'z' => 2]], 'b' => ['c' => true, 'd' => null]],
            Json::object(['b' => ['d' => null, 'c' => true], 'a' => [3, 1, ['z' => 2, 'y' => 1]], 10 => 'x']),
        );
        self::assertSame(['x' => [2, 1]], Json::canonical(['x' => [2, 1]]));
        self::assertSame('text', Json::canonical('text'));
    }

    public function testAShapeIsKeptInOneForm(): void
    {
        $shape = Shape::from('{"coordinates": [19, 47.123456789], "type": "Point", "extra": 1}', 'where');

        self::assertInstanceOf(Shape::class, $shape);
        self::assertSame('{"type":"Point","coordinates":[19.0,47.1234568]}', $shape->asGeoJson());
    }

    /** @return iterable<string, array{string, non-empty-string}> */
    public static function notShapes(): iterable
    {
        yield 'not JSON' => ['{', 'is not GeoJSON'];
        yield 'not an object' => ['"Point"', 'is not a GeoJSON geometry'];
        yield 'an unknown type' => [
            '{"type": "Circle", "coordinates": [1, 2]}',
            'is not a GeoJSON geometry: Point, MultiPoint, LineString, MultiLineString, Polygon, MultiPolygon',
        ];
        yield 'no coordinates' => ['{"type": "Point"}', 'has coordinates that are not numbers'];
        yield 'empty coordinates' => ['{"type": "Point", "coordinates": []}', 'has coordinates that are not numbers'];
        yield 'coordinates as an object' => [
            '{"type": "Point", "coordinates": {"x": 1}}',
            'has coordinates that are not numbers',
        ];
        yield 'text among them' => [
            '{"type": "LineString", "coordinates": [[1, 2], [3, "4"]]}',
            'has coordinates that are not numbers',
        ];
    }

    /** @param non-empty-string $problem */
    #[DataProvider('notShapes')]
    public function testSomethingElseIsNoShape(string $geoJson, string $problem): void
    {
        $refusal = Shape::from($geoJson, 'where');

        self::assertInstanceOf(InvalidValue::class, $refusal);
        self::assertSame('where', $refusal->field);
        self::assertStringStartsWith($problem, $refusal->problem);
    }

    public function testAnOriginIsTrimmedAndEmptyEvidenceIsNone(): void
    {
        $origin = Origin::of('  heard it  ', null, '  ');

        self::assertInstanceOf(Origin::class, $origin);
        self::assertSame('heard it', $origin->text);
        self::assertNull($origin->evidence);
        self::assertSame(
            ' "word for word" ',
            Origin::of('the owner said so', null, ' "word for word" ')->evidence ?? null,
        );
        self::assertEquals(new InvalidValue('origin', 'is empty: say where the memory came from'), Origin::of('   '));
    }

    public function testASpanMayBeAMomentButNotEndBeforeItStarts(): void
    {
        $moment = new DateTimeImmutable('2026-06-01T10:00:00Z');

        self::assertInstanceOf(TimeSpan::class, TimeSpan::between($moment, $moment));
        self::assertEquals(TimeSpan::at($moment), TimeSpan::between($moment, $moment));
        self::assertEquals(
            new InvalidValue('happened_to', 'is before happened_from'),
            TimeSpan::between($moment, $moment->modify('-1 microsecond')),
        );
    }
}
