<?php

declare(strict_types=1);

namespace App\Application\ImportFilterRules\Data;

use App\Domain\Intake\FilterRule;
use App\Domain\Memory\Id;

/** The rules, recorded by that action (none for a dry run). */
final readonly class RulesRecorded
{
    /** @param list<FilterRule> $rules */
    public function __construct(public array $rules, public ?Id $action)
    {
    }
}
