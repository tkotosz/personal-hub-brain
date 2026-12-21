<?php

declare(strict_types=1);

namespace App\Domain\Meaning;

/**
 * A text's vector and the model version that made it: the model, its tokenizer, the prefixes and
 * the pooling, named by one string. Vectors are compared only with vectors of the same version.
 */
final readonly class Embedding
{
    public function __construct(public string $model, public Vector $vector)
    {
    }
}
