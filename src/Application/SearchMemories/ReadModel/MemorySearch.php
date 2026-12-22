<?php

declare(strict_types=1);

namespace App\Application\SearchMemories\ReadModel;

use RuntimeException;

/**
 * Memories found by words in their title, aliases, notes and evidence (by the words' forms, without
 * accents, and inside longer words) and, when the filters hold the question's meaning, by the
 * meaning of what they are about: the question's vector near theirs, within a distance, from
 * vectors of the same model version. Each branch ranks its own list; one list comes out, fused by
 * reciprocal rank (k = 60), each hit naming the branches that found it. A title match ranks before
 * an alias, which ranks before a note or the evidence.
 */
interface MemorySearch
{
    /** How many of the nearest memories the meaning branch ranks at most. */
    public const int NEAREST = 50;

    /** @throws RuntimeException the store is down */
    public function search(SearchFilters $filters): SearchHits;
}
