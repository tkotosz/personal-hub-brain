<?php

declare(strict_types=1);

namespace App\Application\AddFilterRule\Component;

use App\Application\AddFilterRule\Data\RuleRecorded;
use App\Application\AddFilterRule\Data\RuleToRecord;
use App\Application\Shared\Recorder;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\Table;
use RuntimeException;

/** The rule added as one action of whoever asked. */
final readonly class RecordRule
{
    public function __construct(private Recorder $recorder)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(RuleToRecord $add): RuleRecorded|ChangedMeanwhile
    {
        $action = $this->recorder->record(
            $add->by,
            "add the filter rule: {$add->rule->describe()}",
            [RowChange::add(Table::FilterRules, $add->rule->toRow())],
        );

        return $action instanceof ChangedMeanwhile ? $action : new RuleRecorded($add->rule, $action);
    }
}
