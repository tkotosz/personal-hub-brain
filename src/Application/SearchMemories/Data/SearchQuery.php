<?php

declare(strict_types=1);

namespace App\Application\SearchMemories\Data;

use App\Domain\Memory\Maker;

/**
 * What to find: the words, and the filters: a kind, the mind (`owner`, `claude` or `both`), a span
 * when it happened (ISO 8601, either end open), deleted memories too, and how many cards at most
 * (`null` for the usual number).
 */
final readonly class SearchQuery
{
    public function __construct(
        public Maker $reader,
        public string $words,
        public ?string $kind,
        public string $mind,
        public ?string $happenedFrom,
        public ?string $happenedTo,
        public bool $deleted,
        public ?int $most,
    ) {
    }
}
