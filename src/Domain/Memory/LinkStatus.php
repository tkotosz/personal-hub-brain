<?php

declare(strict_types=1);

namespace App\Domain\Memory;

/** How certain a link is: confirmed, or proposed (by the system) and waiting to be kept or removed. */
enum LinkStatus: string
{
    case Confirmed = 'confirmed';
    case Proposed = 'proposed';
}
