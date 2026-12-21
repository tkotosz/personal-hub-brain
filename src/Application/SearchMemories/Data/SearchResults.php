<?php

declare(strict_types=1);

namespace App\Application\SearchMemories\Data;

/** The cards, best first, and how many memories matched in all. */
final readonly class SearchResults
{
    /** @param list<SearchCard> $cards */
    public function __construct(public array $cards, public int $total)
    {
    }
}
