<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Propose;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\Option;

/** `brain:propose <file> [--dry-run]`. */
final readonly class ProposeInput
{
    public function __construct(
        #[Argument('The file: one JSON object a line, each a ProposeBrainMemoryInput as GraphQL takes it '
            . '(proposalId, source {service, recordId}, change: OBSERVED, kind: ACTIVITY, title, …)')]
        public string $file,
        #[Option('Check and classify every line, write nothing')]
        public bool $dryRun = false,
    ) {
    }
}
