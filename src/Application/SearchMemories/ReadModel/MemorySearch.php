<?php

declare(strict_types=1);

namespace App\Application\SearchMemories\ReadModel;

use RuntimeException;

/**
 * Memories found by words in their title, aliases, notes and evidence (by the words' forms, without
 * accents, and inside longer words), ranked: a match in the title before one in an alias, which
 * comes before one in a note or the evidence.
 *
 * Search by meaning is a later addition: the filters would carry the question's meaning, the hits
 * the branches that found them, and the adapters fuse the ranked lists of the branches.
 */
interface MemorySearch
{
    /** @throws RuntimeException the store is down */
    public function search(SearchFilters $filters): SearchHits;
}
