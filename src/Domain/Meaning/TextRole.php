<?php

declare(strict_types=1);

namespace App\Domain\Meaning;

/**
 * What a text is to the model: a question someone searches with, or a passage kept to be found
 * (a memory's text). The model embeds the two differently (its prefixes), so a question is
 * compared with passages.
 */
enum TextRole: string
{
    case Question = 'question';
    case Passage = 'passage';
}
