<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Memory\Id;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\Mind;
use RuntimeException;

/** Valid rows for the tests, as the change log keeps them; each with what the test says differs. */
final class TestRows
{
    private function __construct()
    {
    }

    /**
     * A memory with everything filled in.
     *
     * @param array<string, mixed> $with
     * @return array<string, mixed>
     */
    public static function memory(Id $id, Mind $mind = Mind::Owner, array $with = []): array
    {
        return [
            'mind' => $mind->value,
            'id' => $id->asString(),
            'kind' => 'note',
            'title' => 'Vízóra leolvasás, Örs vezér tere',
            'why' => null,
            'applies_when' => null,
            'origin' => 'the owner said so',
            'origin_mind' => null,
            'origin_id' => null,
            'evidence' => 'read it today: 123,45 m³',
            'happened_from' => '2026-06-01T08:00:00.000000+00:00',
            'happened_to' => '2026-06-01T09:30:00.250000+00:00',
            'happened_in_mind' => null,
            'happened_in_id' => null,
            'happened_shape' => '{"type":"LineString","coordinates":[[19.0402,47.4979],[19.1234567,47.5]]}',
            'recorded_at' => '2026-12-20T10:00:00.000001+00:00',
            'recorded_in_mind' => null,
            'recorded_in_id' => null,
            'recorded_shape' => '{"type":"Point","coordinates":[19.0,47.5]}',
            // as the store gives it back: keys sorted
            'properties' => ['flags' => [true, null, 3], 'meter' => ['reading' => 123.45, 'unit' => 'm³']],
            'made_by' => 'owner',
            'deleted_at' => null,
            ...$with,
        ];
    }

    /**
     * @param array<string, mixed> $with
     * @return array<string, mixed>
     */
    public static function note(Id $id, MemoryRef $memory, array $with = []): array
    {
        return [
            'mind' => $memory->mind->value,
            'id' => $id->asString(),
            'memory_id' => $memory->id->asString(),
            'text' => 'Checked again: still 123,45.',
            'made_by' => 'claude',
            'written_at' => '2026-12-20T11:00:00.000000+00:00',
            ...$with,
        ];
    }

    /**
     * @param array<string, mixed> $with
     * @return array<string, mixed>
     */
    public static function reference(Id $id, MemoryRef $memory, array $with = []): array
    {
        return [
            'mind' => $memory->mind->value,
            'id' => $id->asString(),
            'memory_id' => $memory->id->asString(),
            'address' => 'hub://activities/' . $id->asString(),
            'small_copy' => ['km' => 84.0, 'title' => 'Afternoon Ride'],
            'gone_at' => null,
            'broken_at' => null,
            'made_by' => 'system',
            'added_at' => '2026-12-20T12:00:00.000000+00:00',
            ...$with,
        ];
    }

    /**
     * @param array<string, mixed> $with
     * @return array<string, mixed>
     */
    public static function alias(Id $id, MemoryRef $memory, array $with = []): array
    {
        return [
            'mind' => $memory->mind->value,
            'id' => $id->asString(),
            'memory_id' => $memory->id->asString(),
            'alias' => 'the Balaton loop',
            'made_by' => 'owner',
            ...$with,
        ];
    }

    /**
     * @param array<string, mixed> $with
     * @return array<string, mixed>
     */
    public static function link(Id $id, MemoryRef $from, MemoryRef $to, array $with = []): array
    {
        return [
            'mind' => $from->mind->value,
            'id' => $id->asString(),
            'from_id' => $from->id->asString(),
            'to_mind' => $to->mind->value,
            'to_id' => $to->id->asString(),
            'type' => 'about',
            'status' => 'confirmed',
            'made_by' => 'claude',
            'made_at' => '2026-12-20T13:00:00.000000+00:00',
            ...$with,
        ];
    }

    public static function id(string $id): Id
    {
        $made = Id::from($id);

        return $made instanceof Id ? $made : throw new RuntimeException("{$id} is no id");
    }
}
