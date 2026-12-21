<?php

declare(strict_types=1);

namespace App\Domain\Intake;

/** What a proposal says happened to its record at its service. */
enum Change: string
{
    /** the record as it is now: new, or changed since it was last proposed */
    case Observed = 'observed';
    /** the record was deleted at its service: its identity alone */
    case Deleted = 'deleted';
}
