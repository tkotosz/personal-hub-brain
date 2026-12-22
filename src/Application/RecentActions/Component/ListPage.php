<?php

declare(strict_types=1);

namespace App\Application\RecentActions\Component;

use App\Application\RecentActions\Data\PageOfActions;
use App\Application\RecentActions\ReadModel\ActionHistory;
use App\Application\RecentActions\ReadModel\ActionPage;
use App\Domain\Memory\Id;
use App\Domain\Memory\InvalidValue;
use RuntimeException;

/** A page of the latest actions: 20 unless asked, at most 100, going on after the action given. */
final readonly class ListPage
{
    public const int USUAL = 20;
    public const int MOST = 100;

    public function __construct(private ActionHistory $history)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(PageOfActions $page): ActionPage|InvalidValue
    {
        $first = $page->first ?? self::USUAL;
        if ($first < 1) {
            return new InvalidValue('first', 'must be at least 1');
        }
        $after = null;
        if ($page->after !== null) {
            $after = Id::from($page->after);
            if ($after instanceof InvalidValue) {
                return new InvalidValue('after', 'is not the id of an action');
            }
        }

        return $this->history->page($page->reader, min($first, self::MOST), $after);
    }
}
