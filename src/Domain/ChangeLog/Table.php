<?php

declare(strict_types=1);

namespace App\Domain\ChangeLog;

/** The tables whose rows the change log follows: every change to them belongs to an action. */
enum Table: string
{
    case Memories = 'memories';
    case Notes = 'memory_notes';
    case References = 'memory_references';
    case Aliases = 'memory_aliases';
    case Links = 'memory_links';
    case FilterRules = 'filter_rules';
}
