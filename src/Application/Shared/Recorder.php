<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Application\Shared\Data\By;
use App\Domain\ChangeLog\Action;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\ChangeLog\RowChange;
use App\Domain\Memory\Id;
use App\Domain\Memory\MemoryStore;
use Psr\Clock\ClockInterface;
use RuntimeException;

/** Records row changes as one action of whoever asked, now, with their reason or the use case's own. */
final readonly class Recorder
{
    public function __construct(private MemoryStore $store, private ClockInterface $clock)
    {
    }

    /**
     * The id of the action recorded, or ChangedMeanwhile when a row changed since it was read.
     *
     * @param non-empty-list<RowChange> $changes
     * @throws RuntimeException the store is down
     */
    public function record(By $by, string $reason, array $changes, ?Id $undoes = null): Id|ChangedMeanwhile
    {
        $action = new Action(
            $this->store->nextId(),
            $by->maker,
            $by->reason ?? $reason,
            $by->context,
            $this->clock->now(),
            $undoes,
        );
        $changed = $this->store->record($action, $changes);

        return $changed ?? $action->id;
    }
}
