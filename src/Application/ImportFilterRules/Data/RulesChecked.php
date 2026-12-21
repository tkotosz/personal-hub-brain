<?php

declare(strict_types=1);

namespace App\Application\ImportFilterRules\Data;

use App\Application\Shared\Data\By;
use App\Domain\Intake\FilterRule;

/** Rules read from the file, all of them valid and new. */
final readonly class RulesChecked
{
    /** @param list<FilterRule> $rules */
    public function __construct(public By $by, public array $rules, public bool $dryRun)
    {
    }
}
