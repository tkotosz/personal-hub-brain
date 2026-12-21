<?php

declare(strict_types=1);

namespace App\Application\RemoveAlias\Component;

use App\Application\RemoveAlias\Data\AliasToRecordRemoved;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Recorder;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\Table;
use RuntimeException;

/** The alias removed, as one action; what it gives names the memory the alias was on, as the alias is gone. */
final readonly class RecordRemoval
{
    public function __construct(private Recorder $recorder)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(AliasToRecordRemoved $removal): Recorded|ChangedMeanwhile
    {
        $action = $this->recorder->record(
            $removal->by,
            $removal->reason,
            [RowChange::remove(Table::Aliases, $removal->alias->toRow())],
        );

        return $action instanceof ChangedMeanwhile ? $action : new Recorded($removal->memory->asString(), $action);
    }
}
