<?php

declare(strict_types=1);

namespace App\Application\Shared\Component;

use App\Application\Shared\Data\MemoryToRecord;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Memories;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;

/**
 * The memories a memory points at (its origin, where it happened, where it was recorded) exist
 * and are not deleted: those it newly points at, as one it already pointed at was checked then.
 */
final readonly class CheckPointedMemories
{
    public function __construct(private Memories $memories)
    {
    }

    public function __invoke(MemoryToRecord $memory): MemoryToRecord|NotFound|MemoryIsDeleted
    {
        $before = $memory->before === null ? [] : self::pointed($memory->before);
        foreach (self::pointed($memory->after) as $field => $ref) {
            if ($ref === null || (($before[$field] ?? null)?->equals($ref) ?? false)) {
                continue;
            }
            $found = $this->memories->live($memory->by, $ref->asString(), $field);
            if ($found instanceof InvalidValue) {
                return new NotFound('memory', $ref->asString());
            }
            if (!$found instanceof Memory) {
                return $found;
            }
        }

        return $memory;
    }

    /** @return array{origin_memory: ?MemoryRef, happened_in: ?MemoryRef, recorded_in: ?MemoryRef} */
    private static function pointed(Memory $memory): array
    {
        return [
            'origin_memory' => $memory->origin->memory,
            'happened_in' => $memory->happenedIn,
            'recorded_in' => $memory->recordedIn,
        ];
    }
}
