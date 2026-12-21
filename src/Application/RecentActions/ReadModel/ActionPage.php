<?php

declare(strict_types=1);

namespace App\Application\RecentActions\ReadModel;

/** A page of actions, newest first, whether older ones follow it, and how many the change log holds in all. */
final readonly class ActionPage
{
    /** @param list<ActionSummary> $actions */
    public function __construct(public array $actions, public bool $hasNextPage, public int $total)
    {
    }
}
