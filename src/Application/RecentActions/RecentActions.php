<?php

declare(strict_types=1);

namespace App\Application\RecentActions;

use App\Application\RecentActions\Component\ListPage;
use App\Application\RecentActions\Data\PageOfActions;
use App\Application\RecentActions\ReadModel\ActionPage;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** What changed lately: a page of the change log's actions, newest first. */
final readonly class RecentActions
{
    /** @return Pipeline<PageOfActions, ActionPage, InvalidValue|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PageOfActions::class, 'Recent actions')
            ->pipe(ListPage::class);
    }
}
