<?php

declare(strict_types=1);

namespace App\Application\ImportFilterRules\Component;

use App\Application\ImportFilterRules\Data\RulesChecked;
use App\Application\ImportFilterRules\Data\RulesRecorded;
use App\Application\Shared\Recorder;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\Table;
use App\Domain\Intake\FilterRule;
use RuntimeException;

/** All the rules recorded as one action of whoever imports; a dry run records nothing. */
final readonly class RecordRules
{
    public function __construct(private Recorder $recorder)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(RulesChecked $checked): RulesRecorded|ChangedMeanwhile
    {
        $changes = array_map(
            static fn (FilterRule $rule): RowChange => RowChange::add(Table::FilterRules, $rule->toRow()),
            $checked->rules,
        );
        if ($checked->dryRun || $changes === []) {
            return new RulesRecorded($checked->rules, null);
        }
        $action = $this->recorder->record($checked->by, "Imported the standalone brain's mail rules", $changes);

        return $action instanceof ChangedMeanwhile ? $action : new RulesRecorded($checked->rules, $action);
    }
}
