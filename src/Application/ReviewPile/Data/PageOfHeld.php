<?php

declare(strict_types=1);

namespace App\Application\ReviewPile\Data;

use App\Domain\Intake\HeldPosition;

/**
 * A page of the review pile to list: of one service when named, how many (`null` for the usual
 * number), and the position the page goes on after (`null` for the first page).
 */
final readonly class PageOfHeld
{
    public function __construct(public ?string $service, public ?int $first, public ?HeldPosition $after)
    {
    }
}
