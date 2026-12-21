<?php

declare(strict_types=1);

namespace App\Application\Shared\Data;

use App\Domain\Intake\FilterRule;
use App\Domain\Memory\Id;

/**
 * A filter rule added or removed: the rule, the action recorded to undo it by, and how many held
 * candidates the change decided (none when a rule is removed: what was decided stays).
 */
final readonly class FilterRuleChanged
{
    public function __construct(public FilterRule $rule, public Id $action, public int $settled)
    {
    }
}
