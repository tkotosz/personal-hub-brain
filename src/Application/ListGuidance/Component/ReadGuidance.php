<?php

declare(strict_types=1);

namespace App\Application\ListGuidance\Component;

use App\Application\ListGuidance\Data\GuidanceList;
use App\Application\ListGuidance\Data\GuidanceToList;
use App\Application\Shared\Data\ListedGuidance;
use App\Application\Shared\GuidanceTexts;
use RuntimeException;

/** The memories that guide the agents, not deleted, of the role and the name asked for. */
final readonly class ReadGuidance
{
    public function __construct(private GuidanceTexts $texts)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(GuidanceToList $list): GuidanceList
    {
        return new GuidanceList(array_values(array_filter(
            $this->texts->all(),
            static fn (ListedGuidance $listed): bool =>
                ($list->role === null || $listed->guidance->role === $list->role)
                && ($list->name === null || GuidanceTexts::isCalled($listed, $list->name)),
        )));
    }
}
