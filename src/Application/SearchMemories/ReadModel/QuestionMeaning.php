<?php

declare(strict_types=1);

namespace App\Application\SearchMemories\ReadModel;

use App\Domain\Meaning\Embedding;

/**
 * The question's meaning, for the meaning branch: its vector (and the model version that made it),
 * and the farthest a memory's vector may be from it to be found, so an unrelated memory is not
 * found because it is the nearest.
 */
final readonly class QuestionMeaning
{
    public function __construct(public Embedding $question, public float $maxDistance)
    {
    }
}
