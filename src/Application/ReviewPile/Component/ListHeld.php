<?php

declare(strict_types=1);

namespace App\Application\ReviewPile\Component;

use App\Application\ReviewPile\Data\HeldPage;
use App\Application\ReviewPile\Data\PageOfHeld;
use App\Domain\Intake\Candidates;
use App\Domain\Memory\InvalidValue;
use RuntimeException;

/** A page of the held candidates, oldest first: 20 unless asked, at most 100, going on after the position given. */
final readonly class ListHeld
{
    public const int USUAL = 20;
    public const int MOST = 100;

    public function __construct(private Candidates $candidates)
    {
    }

    /** @throws RuntimeException the inbox is down */
    public function __invoke(PageOfHeld $page): HeldPage|InvalidValue
    {
        $first = $page->first ?? self::USUAL;
        if ($first < 1) {
            return new InvalidValue('first', 'must be at least 1');
        }
        $first = min($first, self::MOST);
        $found = $this->candidates->held($page->service, $page->after, $first + 1);

        return new HeldPage(
            array_slice($found, 0, $first),
            count($found) > $first,
            $this->candidates->countHeld($page->service),
        );
    }
}
