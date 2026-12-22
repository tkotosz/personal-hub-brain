<?php

declare(strict_types=1);

namespace App\Application\SearchMemories\Data;

/**
 * The cards, best first, and how many memories matched in all; whether search by meaning was
 * skipped (the embedder did not answer in time): then the cards are found by words alone.
 */
final readonly class SearchResults
{
    /** @param list<SearchCard> $cards */
    public function __construct(public array $cards, public int $total, public bool $meaningSkipped)
    {
    }
}
