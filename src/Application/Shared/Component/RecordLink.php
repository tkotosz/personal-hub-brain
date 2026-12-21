<?php

declare(strict_types=1);

namespace App\Application\Shared\Component;

use App\Application\Shared\Data\LinkToRecord;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Recorder;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\Table;

/** The link added or removed, as one action; what it gives names the memory the link goes from. */
final readonly class RecordLink
{
    public function __construct(private Recorder $recorder)
    {
    }

    public function __invoke(LinkToRecord $link): Recorded|ChangedMeanwhile
    {
        $change = $link->removes
            ? RowChange::remove(Table::Links, $link->link->toRow())
            : RowChange::add(Table::Links, $link->link->toRow());
        $action = $this->recorder->record($link->by, $link->reason, [$change]);
        return $action instanceof ChangedMeanwhile ? $action : new Recorded($link->link->from->asString(), $action);
    }
}
