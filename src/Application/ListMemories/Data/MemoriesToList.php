<?php

declare(strict_types=1);

namespace App\Application\ListMemories\Data;

use App\Domain\Memory\Maker;

/**
 * A page of memories to list: who asks, whose mind, their kind (`null` for every kind), the span they
 * happened in (ISO 8601, either end open), their order (`latest` or `score`), how many (`null` for the
 * usual number), and the memory the page goes on after (its UUID).
 */
final readonly class MemoriesToList
{
    public function __construct(
        public Maker $reader,
        public string $mind,
        public ?string $kind,
        public ?string $happenedFrom,
        public ?string $happenedTo,
        public string $order,
        public ?int $first,
        public ?string $after,
    ) {
    }
}
