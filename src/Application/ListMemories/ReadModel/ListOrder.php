<?php

declare(strict_types=1);

namespace App\Application\ListMemories\ReadModel;

/** What a list starts with. */
enum ListOrder: string
{
    /** The one that started latest; those without a time last, the latest recorded first. */
    case Latest = 'latest';
    /**
     * The highest score; alike (most have none, which counts as 0) the newest, by when it started or,
     * without a time, when it was recorded.
     */
    case Score = 'score';
}
