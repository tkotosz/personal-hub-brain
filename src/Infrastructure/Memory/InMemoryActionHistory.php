<?php

declare(strict_types=1);

namespace App\Infrastructure\Memory;

use App\Application\RecentActions\ReadModel\ActionHistory;
use App\Application\RecentActions\ReadModel\ActionPage;
use App\Application\RecentActions\ReadModel\ActionSummary;
use App\Domain\ChangeLog\RecordedAction;
use App\Domain\Memory\Id;
use App\Domain\Memory\Maker;

/** RecentActions' read model over the in-memory store's change log, for the tests; ordered as PostgresActionHistory. */
final readonly class InMemoryActionHistory implements ActionHistory
{
    public function __construct(private InMemoryMemoryStore $store)
    {
    }

    public function page(Maker $reader, int $first, ?Id $after): ActionPage
    {
        $log = array_values(array_filter(
            $this->store->log(),
            static fn (RecordedAction $recorded): bool => $recorded->isOpenTo($reader),
        ));
        $total = count($log);
        $newestFirst = array_reverse($log);
        if ($after !== null) {
            $position = array_find_key(
                $newestFirst,
                static fn (RecordedAction $recorded): bool => $recorded->action->id->equals($after),
            );
            // an action that is not in the log has none before it
            $newestFirst = $position === null ? [] : array_slice($newestFirst, $position + 1);
        }
        $page = array_slice($newestFirst, 0, $first);

        return new ActionPage(
            array_map(
                fn (RecordedAction $recorded): ActionSummary => ActionSummary::of(
                    $this->store->recorded($recorded->action->id) ?? $recorded,
                ),
                $page,
            ),
            count($newestFirst) > $first,
            $total,
        );
    }
}
