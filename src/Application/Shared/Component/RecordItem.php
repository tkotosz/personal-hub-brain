<?php

declare(strict_types=1);

namespace App\Application\Shared\Component;

use App\Application\Shared\Data\ItemToRecord;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Recorder;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\ChangeLog\RowChange;

/**
 * The note, reference, alias or link added, changed or removed, as one action; nothing when it is
 * unchanged. What it gives names the item and the memory it is on.
 */
final readonly class RecordItem
{
    public function __construct(private Recorder $recorder)
    {
    }

    public function __invoke(ItemToRecord $item): Recorded|ChangedMeanwhile
    {
        if ($item->before === $item->after) {
            return new Recorded($item->item->asString(), null, $item->memory->asString());
        }
        $change = match (true) {
            $item->before === null => RowChange::add($item->table, $item->after ?? []),
            $item->after === null => RowChange::remove($item->table, $item->before),
            default => RowChange::update($item->table, $item->before, $item->after),
        };
        $action = $this->recorder->record($item->by, $item->reason, [$change]);

        return $action instanceof ChangedMeanwhile
            ? $action
            : new Recorded($item->item->asString(), $action, $item->memory->asString());
    }
}
