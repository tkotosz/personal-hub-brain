<?php

declare(strict_types=1);

namespace App\Presentation\Cli;

use App\Presentation\Cli\EmbedAll\EmbedAllCommand;
use App\Presentation\Cli\EmbedderServe\EmbedderServeCommand;
use App\Presentation\Cli\Import\ImportCommand;
use App\Presentation\Cli\ImportFilterRules\ImportFilterRulesCommand;
use App\Presentation\Cli\Intake\IntakeCommand;
use App\Presentation\Cli\Migrate\MigrateCommand;
use App\Presentation\Cli\Propose\ProposeCommand;
use App\Presentation\Cli\Worker\WorkerCommand;
use Turnout\Console\Commands;

/** The console commands `vendor/bin/turnout` lists beside its own: the `-migrate`, `-worker` and `embedder` containers run them. */
final readonly class Cli implements Commands
{
    public function commands(): array
    {
        return [
            MigrateCommand::class,
            WorkerCommand::class,
            ImportCommand::class,
            IntakeCommand::class,
            ImportFilterRulesCommand::class,
            ProposeCommand::class,
            EmbedderServeCommand::class,
            EmbedAllCommand::class,
        ];
    }
}
