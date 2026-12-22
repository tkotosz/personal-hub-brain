<?php

declare(strict_types=1);

namespace App\Application\RecentActions\ReadModel;

use App\Domain\Memory\Id;
use App\Domain\Memory\Maker;
use RuntimeException;

/** The change log, as RecentActions lists it. */
interface ActionHistory
{
    /**
     * The actions recorded before `$after` (the latest when none), newest first, at most `$first`
     * of them. An action that is not in the log has none before it. Newest is by the order they
     * were recorded in, not by id.
     *
     * @param positive-int $first
     * @throws RuntimeException the store is down
     */
    public function page(Maker $reader, int $first, ?Id $after): ActionPage;
}
