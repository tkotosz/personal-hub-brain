<?php

declare(strict_types=1);

namespace App\Application\ListGuidance;

use App\Application\ListGuidance\Component\ReadGuidance;
use App\Application\ListGuidance\Data\GuidanceList;
use App\Application\ListGuidance\Data\GuidanceToList;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The core memories and skills: what is in force, and what waits for the owner. */
final readonly class ListGuidance
{
    /** @return Pipeline<GuidanceToList, GuidanceList, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(GuidanceToList::class, 'List guidance')
            ->pipe(ReadGuidance::class);
    }
}
