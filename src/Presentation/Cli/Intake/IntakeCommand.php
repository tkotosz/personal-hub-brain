<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Intake;

use Turnout\Console\Command;
use Turnout\Console\NoInput;
use Turnout\Console\Outcome;
use Turnout\Console\SomethingBroke;
use Turnout\Pipeline\Pipeline;

/**
 * `brain:intake`: the intake decides every candidate still waiting, oldest first, and tells what
 * it did ("12 in: 10 kept, 2 held").
 */
#[Command('brain:intake', 'Decides every waiting candidate and carries the decisions out')]
final readonly class IntakeCommand
{
    /** @return Pipeline<NoInput, Outcome, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NoInput::class, 'Intake command')
            ->pipe(RunIntake::class)
            ->pipeError(SomethingBroke::class);
    }
}
