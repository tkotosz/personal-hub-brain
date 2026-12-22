<?php

declare(strict_types=1);

namespace App\Presentation\Cli\EmbedderServe;

use App\Presentation\Embedder\Served;
use Turnout\Console\Outcome;
use Turnout\Console\Tone;

/** How many texts the embedder made vectors for, and that it stopped as asked. */
final readonly class SayServed
{
    public function __invoke(Served $served): Outcome
    {
        return Outcome::text("Embedded {$served->texts} text(s).")->with(Tone::Note, 'Stopped, as asked.');
    }
}
