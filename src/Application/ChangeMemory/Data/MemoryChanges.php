<?php

declare(strict_types=1);

namespace App\Application\ChangeMemory\Data;

use App\Application\Shared\Data\By;

/**
 * Fields of a memory to change, by name (title, why, applies_when, origin, origin_memory, evidence,
 * happened_from, happened_to, happened_in, happened_shape, recorded_in, recorded_shape,
 * properties), written as when it is made; null empties one. A field not named stays as it is. Its
 * kind never changes.
 */
final readonly class MemoryChanges
{
    /** @param array<string, mixed> $fields */
    public function __construct(public By $by, public string $memory, public array $fields)
    {
    }
}
