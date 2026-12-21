<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Import;

use Turnout\Console\Command;
use Turnout\Console\Outcome;
use Turnout\Console\SomethingBroke;
use Turnout\Pipeline\Pipeline;

/**
 * `brain:import`: memories brought in from a JSON file exactly as they were (ids, makers and times
 * kept), by the system, as one action; `--dry-run` checks them only.
 */
#[Command('brain:import', 'Imports memories with their notes, aliases, references and links, as one action')]
final readonly class ImportCommand
{
    /** @return Pipeline<ImportInput, Outcome, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ImportInput::class, 'Import command')
            ->pipe(RunImport::class)
            ->pipeError(SomethingBroke::class);
    }
}
