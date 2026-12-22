<?php

declare(strict_types=1);

namespace App\Application\EmbedAllAgain;

use App\Application\EmbedAllAgain\Component\MarkAllStale;
use App\Application\EmbedAllAgain\Data\AllMarked;
use App\Application\EmbedAllAgain\Data\EverythingToEmbed;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** Every memory embedded again, as after a change of the model: each marked stale, for the worker to embed. */
final readonly class EmbedAllAgain
{
    /** @return Pipeline<EverythingToEmbed, AllMarked, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(EverythingToEmbed::class, 'Embed all again')
            ->pipe(MarkAllStale::class);
    }
}
