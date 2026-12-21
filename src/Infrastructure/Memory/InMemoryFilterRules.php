<?php

declare(strict_types=1);

namespace App\Infrastructure\Memory;

use App\Domain\Intake\FilterRule;
use App\Domain\Intake\FilterRules;

/** Filter rules in memory: what the tests set up, and what production has until the rules have a store. */
final class InMemoryFilterRules implements FilterRules
{
    /** @param list<FilterRule> $rules oldest first */
    public function __construct(private array $rules)
    {
    }

    public function add(FilterRule $rule): void
    {
        $this->rules[] = $rule;
    }

    public function all(): array
    {
        return array_reverse($this->rules);
    }
}
