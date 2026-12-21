<?php

declare(strict_types=1);

namespace App\Presentation\Cli\ImportFilterRules;

use Turnout\Console\Command;
use Turnout\Console\Outcome;
use Turnout\Console\SomethingBroke;
use Turnout\Pipeline\Pipeline;

/**
 * `brain:import-filter-rules`: the standalone brain's mail rules brought in from a JSON file as
 * filter rules (ids, makers and times kept), by the system, as one action; `--dry-run` checks them only.
 */
#[Command('brain:import-filter-rules', "Imports the standalone brain's mail rules as filter rules, as one action")]
final readonly class ImportFilterRulesCommand
{
    /** @return Pipeline<ImportFilterRulesInput, Outcome, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ImportFilterRulesInput::class, 'Import filter rules command')
            ->pipe(RunImportFilterRules::class)
            ->pipeError(SomethingBroke::class);
    }
}
