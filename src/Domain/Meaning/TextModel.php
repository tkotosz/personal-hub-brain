<?php

declare(strict_types=1);

namespace App\Domain\Meaning;

/**
 * The model inside the embedder: one text at a time made its vector. A text longer than the model
 * takes is cut at its limit. The same text in the same role always gives the same vector.
 */
interface TextModel
{
    /** The version its vectors are made by: the model, its tokenizer, the prefixes and the pooling. */
    public function version(): string;

    public function embed(TextRole $role, string $text): Embedding;
}
