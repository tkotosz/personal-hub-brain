<?php

declare(strict_types=1);

namespace App\Application\ReviewPile;

use App\Application\ReviewPile\Component\ListHeld;
use App\Application\ReviewPile\Data\HeldPage;
use App\Application\ReviewPile\Data\PageOfHeld;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** What the intake could not decide: a page of the held proposals, oldest first, each with the choices to answer it by. */
final readonly class ReviewPile
{
    /** @return Pipeline<PageOfHeld, HeldPage, InvalidValue|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PageOfHeld::class, 'Review pile')
            ->pipe(ListHeld::class);
    }
}
