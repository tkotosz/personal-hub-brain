<?php

declare(strict_types=1);

namespace App\Application\ImportMemories\Component;

use App\Application\ImportMemories\Data\Imported;
use App\Application\ImportMemories\Data\ImportPlan;
use App\Application\Shared\Recorder;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\Table;
use RuntimeException;

/** Every row added as one action (the memories first, then what is on them and the links); nothing on a dry run. */
final readonly class RecordImport
{
    public function __construct(private Recorder $recorder)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(ImportPlan $plan): Imported|ChangedMeanwhile
    {
        if ($plan->dryRun) {
            return Imported::of($plan, null);
        }
        $changes = [];
        foreach ($plan->memories as $memory) {
            $changes[] = RowChange::add(Table::Memories, $memory->toRow());
        }
        foreach ($plan->notes as $note) {
            $changes[] = RowChange::add(Table::Notes, $note->toRow());
        }
        foreach ($plan->aliases as $alias) {
            $changes[] = RowChange::add(Table::Aliases, $alias->toRow());
        }
        foreach ($plan->references as $reference) {
            $changes[] = RowChange::add(Table::References, $reference->toRow());
        }
        foreach ($plan->links as $link) {
            $changes[] = RowChange::add(Table::Links, $link->toRow());
        }
        $count = count($plan->memories);
        $action = $this->recorder->record($plan->by, "Imported {$count} memories", $changes);

        return $action instanceof ChangedMeanwhile ? $action : Imported::of($plan, $action);
    }
}
