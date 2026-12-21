<?php

declare(strict_types=1);

namespace App\Application\RemoveFilterRule;

use App\Application\RemoveFilterRule\Component\FindRule;
use App\Application\RemoveFilterRule\Component\RecordRemoval;
use App\Application\RemoveFilterRule\Data\FilterRuleToRemove;
use App\Application\Shared\Data\FilterRuleChanged;
use App\Application\Shared\Error\NotFound;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** A filter rule is removed as one action (undoing it brings the rule back); what it decided stays decided. */
final readonly class RemoveFilterRule
{
    /** @return Pipeline<FilterRuleToRemove, FilterRuleChanged, InvalidValue|NotFound|ChangedMeanwhile|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(FilterRuleToRemove::class, 'Remove a filter rule')
            ->pipe(FindRule::class)
            ->pipe(RecordRemoval::class);
    }
}
