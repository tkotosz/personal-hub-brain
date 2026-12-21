<?php

declare(strict_types=1);

namespace App\Application\RemoveFilterRule\Component;

use App\Application\RemoveFilterRule\Data\RuleToTakeAway;
use App\Application\Shared\Data\FilterRuleChanged;
use App\Application\Shared\Recorder;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\Table;
use RuntimeException;

/** The rule removed as one action of whoever asked; what it decided stays decided. */
final readonly class RecordRemoval
{
    public function __construct(private Recorder $recorder)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(RuleToTakeAway $remove): FilterRuleChanged|ChangedMeanwhile
    {
        $action = $this->recorder->record(
            $remove->by,
            "remove the filter rule: {$remove->rule->describe()}",
            [RowChange::remove(Table::FilterRules, $remove->rule->toRow())],
        );

        return $action instanceof ChangedMeanwhile ? $action : new FilterRuleChanged($remove->rule, $action, 0);
    }
}
