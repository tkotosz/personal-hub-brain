<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\SearchMemories;

use App\Application\SearchMemories\ReadModel\MemorySearch;
use App\Application\SearchMemories\ReadModel\SearchFilters;
use App\Application\SearchMemories\ReadModel\SearchHit;
use App\Application\SearchMemories\ReadModel\SearchHits;

/** A search giving the hits it was made with, and keeping the filters it was asked with. */
final class RecordingSearch implements MemorySearch
{
    public ?SearchFilters $asked = null;

    /** @param list<SearchHit> $hits */
    public function __construct(private readonly array $hits, private readonly int $total)
    {
    }

    public function search(SearchFilters $filters): SearchHits
    {
        $this->asked = $filters;

        return new SearchHits($this->hits, $this->total);
    }
}
