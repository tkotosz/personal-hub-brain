<?php

declare(strict_types=1);

namespace App\Application\ListFilterRules;

use App\Application\ListFilterRules\Component\ReadRules;
use App\Application\ListFilterRules\Data\FilterRuleList;
use App\Application\ListFilterRules\Data\FilterRulesToList;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The owner's filter rules, the newest first; of one service when asked. */
final readonly class ListFilterRules
{
    /** @return Pipeline<FilterRulesToList, FilterRuleList, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(FilterRulesToList::class, 'List filter rules')
            ->pipe(ReadRules::class);
    }
}
