<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Import;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\Option;

/** `brain:import <file> [--dry-run] [--context=…] [--reason=…]`. */
final readonly class ImportInput
{
    public function __construct(
        #[Argument('The JSON file: {"memories": [...], "notes": [...], "aliases": [...], "references": [...], '
            . '"links": [...]}, rows in the change log\'s shape')]
        public string $file,
        #[Option('Check everything, record nothing')]
        public bool $dryRun = false,
        #[Option('Where the import runs, kept with the action')]
        public string $context = 'brain:import',
        #[Option('Why, kept with the action (default: "Imported <n> memories")')]
        public ?string $reason = null,
    ) {
    }
}
