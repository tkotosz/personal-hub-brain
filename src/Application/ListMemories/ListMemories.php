<?php

declare(strict_types=1);

namespace App\Application\ListMemories;

use App\Application\ListMemories\Component\ListPage;
use App\Application\ListMemories\Data\MemoriesToList;
use App\Application\ListMemories\ReadModel\MemoryPage;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The owner's memories of a kind, by when they happened, without searching for words: a page, the latest first. */
final readonly class ListMemories
{
    /** @return Pipeline<MemoriesToList, MemoryPage, InvalidValue|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(MemoriesToList::class, 'List memories')
            ->pipe(ListPage::class);
    }
}
