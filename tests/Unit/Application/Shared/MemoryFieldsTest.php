<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Shared;

use App\Application\Shared\MemoryFields;
use App\Domain\Memory\InvalidValue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** A request's memory fields turned into its row's columns, and each kind of value refused. */
final class MemoryFieldsTest extends TestCase
{
    public function testEachKindOfFieldBecomesItsColumns(): void
    {
        self::assertSame([
            'title' => 'Trip',
            'origin_mind' => 'owner',
            'origin_id' => '00000000-0000-7000-8000-000000000001',
            'happened_from' => '2026-06-01T06:00:00.000000+00:00',
            'happened_in_mind' => null,
            'happened_in_id' => null,
            'happened_shape' => '{"type":"Point","coordinates":[19.1234568,47.5]}',
            'properties' => ['sport' => 'cycling'],
        ], MemoryFields::columns([
            'title' => 'Trip',
            'origin_memory' => 'owner/00000000-0000-7000-8000-000000000001',
            'happened_from' => '2026-06-01T08:00:00+02:00',
            'happened_in' => null,
            'happened_shape' => '{"type": "Point", "coordinates": [19.12345678, 47.5]}',
            'properties' => ['sport' => 'cycling'],
        ]));
    }

    public function testAFieldThatCantBeSetIsRefused(): void
    {
        $refused = MemoryFields::columns(['made_by' => 'claude']);

        self::assertInstanceOf(InvalidValue::class, $refused);
        self::assertSame('made_by', $refused->field);
        self::assertStringStartsWith('is not a field that can be set: title, why', $refused->problem);
    }

    /** @return iterable<string, array{string, mixed, non-empty-string}> */
    public static function refusals(): iterable
    {
        yield 'text that is not text' => ['title', 12, 'is not text'];
        yield 'a memory that is no mind/id' => ['happened_in', 'Balaton', 'is not a memory: mind/id, as owner/<id>'];
        yield 'a moment in words' => ['happened_from', 'yesterday', '"yesterday" is not a date and time in ISO 8601'];
        yield 'a shape that is not GeoJSON' => ['recorded_shape', 'here', 'is not GeoJSON'];
        yield 'properties that are not an object' => ['properties', 'sport: cycling', 'is not a JSON object'];
    }

    /** @param non-empty-string $problem */
    #[DataProvider('refusals')]
    public function testAValueTheFieldCantHoldIsRefused(string $field, mixed $value, string $problem): void
    {
        $refused = MemoryFields::columns([$field => $value]);

        self::assertInstanceOf(InvalidValue::class, $refused);
        self::assertSame($field, $refused->field);
        self::assertStringStartsWith($problem, $refused->problem);
    }
}
