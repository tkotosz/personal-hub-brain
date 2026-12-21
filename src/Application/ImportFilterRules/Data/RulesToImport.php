<?php

declare(strict_types=1);

namespace App\Application\ImportFilterRules\Data;

use App\Application\Shared\Data\By;

/**
 * The standalone brain's mail rules to bring in, as it kept them: `id`, `action` (keep or forget),
 * `sender` (an address, or a domain), `subject` (or null), `made_by` and `made_at`. A dry run only
 * checks them.
 */
final readonly class RulesToImport
{
    /** @param list<array<string, mixed>> $rows */
    public function __construct(public By $by, public array $rows, public bool $dryRun)
    {
    }
}
