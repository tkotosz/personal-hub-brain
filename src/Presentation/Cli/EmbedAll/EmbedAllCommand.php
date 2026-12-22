<?php

declare(strict_types=1);

namespace App\Presentation\Cli\EmbedAll;

use Turnout\Console\Command;
use Turnout\Console\NoInput;
use Turnout\Console\Outcome;
use Turnout\Console\SomethingBroke;
use Turnout\Pipeline\Pipeline;

/**
 * `brain:embed-all`: every memory marked to be embedded again (after a change of the embedder's
 * model version); the worker makes their vectors, a batch at a time.
 */
#[Command('brain:embed-all', 'Marks every memory to be embedded again (after a model change)')]
final readonly class EmbedAllCommand
{
    /** @return Pipeline<NoInput, Outcome, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NoInput::class, 'Embed all command')
            ->pipe(RunEmbedAll::class)
            ->pipeError(SomethingBroke::class);
    }
}
