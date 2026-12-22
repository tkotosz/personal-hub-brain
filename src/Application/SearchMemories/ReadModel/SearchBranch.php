<?php

declare(strict_types=1);

namespace App\Application\SearchMemories\ReadModel;

/**
 * The ranked lists a search fuses, each a way a memory can be found: its words' forms in Hungarian
 * or in English, their spelling (without accents, a near spelling, inside a longer word), and its
 * meaning (the question's vector near the memory's).
 */
enum SearchBranch: string
{
    case Hungarian = 'hungarian';
    case English = 'english';
    case Spelling = 'spelling';
    case Meaning = 'meaning';
}
