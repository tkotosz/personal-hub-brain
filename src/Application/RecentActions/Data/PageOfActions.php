<?php

declare(strict_types=1);

namespace App\Application\RecentActions\Data;

use App\Domain\Memory\Maker;

/** A page of actions to list: how many (`null` for the usual number), and the action the page goes on after. */
final readonly class PageOfActions
{
    public function __construct(public Maker $reader, public ?int $first, public ?string $after)
    {
    }
}
