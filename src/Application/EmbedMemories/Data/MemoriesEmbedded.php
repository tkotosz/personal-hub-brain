<?php

declare(strict_types=1);

namespace App\Application\EmbedMemories\Data;

/**
 * What a batch did: how many vectors were made, how many memories' texts had not changed (their
 * vectors kept), how many vectors of gone or deleted memories were removed, and whether more stale
 * ones wait.
 */
final readonly class MemoriesEmbedded
{
    public function __construct(public int $embedded, public int $unchanged, public int $removed, public bool $more)
    {
    }
}
