<?php

declare(strict_types=1);

namespace App\Application\SearchMemories;

use App\Application\SearchMemories\Component\Search;
use App\Application\SearchMemories\Data\SearchQuery;
use App\Application\SearchMemories\Data\SearchResults;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** Memories are found by words, ranked, as short cards saying where each matched. */
final readonly class SearchMemories
{
    /** @return Pipeline<SearchQuery, SearchResults, InvalidValue|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SearchQuery::class, 'Search memories')
            ->pipe(Search::class);
    }
}
