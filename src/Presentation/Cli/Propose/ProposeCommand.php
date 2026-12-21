<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Propose;

use Turnout\Console\Command;
use Turnout\Console\Outcome;
use Turnout\Console\SomethingBroke;
use Turnout\Pipeline\Pipeline;

/**
 * `brain:propose`: the records of a file of JSON lines proposed as memories (what a hub service
 * proposes through `proposeBrainMemory`), then the intake decides them all; `--dry-run` checks and
 * classifies every line and writes nothing.
 */
#[Command('brain:propose', 'Proposes the records of a file of JSON lines as memories and lets the intake decide them')]
final readonly class ProposeCommand
{
    /** @return Pipeline<ProposeInput, Outcome, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ProposeInput::class, 'Propose command')
            ->pipe(RunPropose::class)
            ->pipeError(SomethingBroke::class);
    }
}
