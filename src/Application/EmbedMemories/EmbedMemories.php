<?php

declare(strict_types=1);

namespace App\Application\EmbedMemories;

use App\Application\EmbedMemories\Component\EmbedStale;
use App\Application\EmbedMemories\Data\MemoriesEmbedded;
use App\Application\EmbedMemories\Data\MemoriesToEmbed;
use App\Application\EmbedMemories\Error\EmbedderNotAnswering;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The memories whose vectors are stale get them made again by the embedder, a batch at a time. */
final readonly class EmbedMemories
{
    /** @return Pipeline<MemoriesToEmbed, MemoriesEmbedded, EmbedderNotAnswering|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(MemoriesToEmbed::class, 'Embed memories')
            ->pipe(EmbedStale::class);
    }
}
