<?php

declare(strict_types=1);

namespace App\Application\SearchMemories\ReadModel;

/** The hits, best first, at most as many as asked, and how many matched in all. */
final readonly class SearchHits
{
    /** @param list<SearchHit> $hits */
    public function __construct(public array $hits, public int $total)
    {
    }
}
