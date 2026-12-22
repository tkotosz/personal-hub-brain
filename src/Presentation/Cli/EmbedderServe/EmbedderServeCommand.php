<?php

declare(strict_types=1);

namespace App\Presentation\Cli\EmbedderServe;

use App\Presentation\Embedder\Listening;
use App\Presentation\Embedder\Serve;
use Turnout\Console\AnswersQuestions;
use Turnout\Console\Command;
use Turnout\Console\Outcome;
use Turnout\Console\SomethingBroke;
use Turnout\Console\Terminal;
use Turnout\Pipeline\Answer;
use Turnout\Pipeline\Pipeline;

/**
 * `embedder:serve`: the embedder, what the `embedder` container runs: the model loaded, then texts
 * in, vectors out (Serve), on the brain's network only. A line once it listens, on the standard
 * output (the container's log). SIGTERM (a deploy) or Ctrl+C stops it between two texts.
 *
 * @implements AnswersQuestions<EmbedderServeInput>
 */
#[Command('embedder:serve', 'Serve the model: texts in, vectors out, until stopped')]
final readonly class EmbedderServeCommand implements AnswersQuestions
{
    public function answers(Terminal $terminal, object $input): array
    {
        return [
            Answer::to(Listening::class, static function (Listening $listening) use ($terminal): null {
                $terminal->writeln("Listening on {$listening->address}: {$listening->model}");

                return null;
            }),
        ];
    }

    /** @return Pipeline<EmbedderServeInput, Outcome, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(EmbedderServeInput::class, 'Embedder serve command')
            ->pipe(ToServeOrders::class)
            ->pipe(Serve::class)
            ->pipe(SayServed::class)
            ->pipeError(SomethingBroke::class);
    }
}
