<?php

declare(strict_types=1);

namespace App\Application\MergeMemories\Component;

use App\Domain\ChangeLog\RowChange;

/** The merge's changes as PlanMerge collects them, with what they move, drop and fill. */
final class MergeTally
{
    /** @var list<RowChange> */
    public array $changes = [];

    public int $notes = 0;

    /** @var list<string> the moved references' addresses */
    public array $references = [];

    public int $aliases = 0;

    public int $links = 0;

    /** other memories pointing at the one merged */
    public int $pointing = 0;

    /** @var list<string> what is dropped instead of moved, and why */
    public array $dropped = [];

    /** @var list<string> the fields filled from the memory merged */
    public array $filled = [];
}
