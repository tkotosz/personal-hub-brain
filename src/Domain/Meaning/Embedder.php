<?php

declare(strict_types=1);

namespace App\Domain\Meaning;

/**
 * The brain's embedder: texts in, their meaning out, one vector each, in order. The model runs in
 * the brain's own `embedder` service; no text leaves the server. A question is answered before
 * the passages waiting.
 */
interface Embedder
{
    /**
     * @param non-empty-list<string> $texts
     * @return non-empty-list<Embedding> one for each text, in the same order
     * @throws EmbedderDown it did not answer in time, or answered something else
     */
    public function embed(TextRole $role, array $texts): array;
}
