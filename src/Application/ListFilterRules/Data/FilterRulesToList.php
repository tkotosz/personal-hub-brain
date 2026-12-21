<?php

declare(strict_types=1);

namespace App\Application\ListFilterRules\Data;

/** The filter rules to list: every one, or only those of a service. */
final readonly class FilterRulesToList
{
    public function __construct(public ?string $service)
    {
    }
}
