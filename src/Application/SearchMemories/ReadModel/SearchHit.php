<?php

declare(strict_types=1);

namespace App\Application\SearchMemories\ReadModel;

use App\Domain\Memory\Kind;
use App\Domain\Memory\MemoryRef;
use DateTimeImmutable;

/**
 * A memory a search found, with the text it was found in (its title, aliases, notes and evidence),
 * and the branches that found it.
 */
final readonly class SearchHit
{
    /**
     * @param list<string> $aliases
     * @param non-empty-list<SearchBranch> $foundBy
     */
    public function __construct(
        public MemoryRef $memory,
        public Kind $kind,
        public string $title,
        public array $aliases,
        public string $notes,
        public string $evidence,
        public ?DateTimeImmutable $happenedFrom,
        public ?DateTimeImmutable $happenedTo,
        public bool $deleted,
        public array $foundBy,
    ) {
    }
}
