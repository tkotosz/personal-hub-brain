<?php

declare(strict_types=1);

namespace App\Application\ListGuidance\Data;

use App\Application\Shared\Data\ListedGuidance;

/** What guides the agents, or waits to, the first asked for first. */
final readonly class GuidanceList
{
    /** @param list<ListedGuidance> $guidance */
    public function __construct(public array $guidance)
    {
    }
}
