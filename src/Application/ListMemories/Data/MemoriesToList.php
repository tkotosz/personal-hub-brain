<?php

declare(strict_types=1);

namespace App\Application\ListMemories\Data;

/**
 * A page of memories to list: their kind, the span they happened in (ISO 8601, either end open), how
 * many (`null` for the usual number), and the memory the page goes on after (its UUID).
 */
final readonly class MemoriesToList
{
    public function __construct(
        public string $kind,
        public ?string $happenedFrom,
        public ?string $happenedTo,
        public ?int $first,
        public ?string $after,
    ) {
    }
}
