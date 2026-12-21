<?php

declare(strict_types=1);

namespace App\Application\ReviewPile\Data;

use App\Domain\Intake\Candidate;

/** A page of the review pile, oldest first, whether more follow it, and how many are held in all (of that service, when one was named). */
final readonly class HeldPage
{
    /** @param list<Candidate> $held */
    public function __construct(public array $held, public bool $hasNextPage, public int $total)
    {
    }
}
