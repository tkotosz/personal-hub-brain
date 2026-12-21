<?php

declare(strict_types=1);

namespace App\Presentation\Cli\ImportFilterRules;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\Option;

/** `brain:import-filter-rules <file> [--dry-run]`. */
final readonly class ImportFilterRulesInput
{
    public function __construct(
        #[Argument('The JSON file: a list of {"id", "action": "keep"|"forget", "sender", "subject": text|null, '
            . '"made_by", "made_at"}, the standalone brain\'s mail rules')]
        public string $file,
        #[Option('Check everything, record nothing')]
        public bool $dryRun = false,
    ) {
    }
}
