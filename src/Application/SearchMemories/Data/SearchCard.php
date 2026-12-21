<?php

declare(strict_types=1);

namespace App\Application\SearchMemories\Data;

use App\Domain\Memory\Kind;
use App\Domain\Memory\MemoryRef;
use DateTimeImmutable;

/**
 * A memory found: enough to choose it, and where the words matched ("title", "alias \"the Balaton
 * loop\"", "a note", "its evidence", "a near spelling").
 */
final readonly class SearchCard
{
    /** @param list<string> $matchedIn */
    public function __construct(
        public MemoryRef $memory,
        public Kind $kind,
        public string $title,
        public ?DateTimeImmutable $happenedFrom,
        public ?DateTimeImmutable $happenedTo,
        public bool $deleted,
        public array $matchedIn,
    ) {
    }
}
