<?php

declare(strict_types=1);

namespace App\Application\EmbedText;

use App\Application\EmbedText\Component\Embed;
use App\Application\EmbedText\Data\TextToEmbed;
use App\Domain\Meaning\Embedding;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The embedder's work: one text, as a question or a passage, made its vector by the model. */
final readonly class EmbedText
{
    /** @return Pipeline<TextToEmbed, Embedding, InvalidValue|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(TextToEmbed::class, 'Embed text')
            ->pipe(Embed::class);
    }
}
