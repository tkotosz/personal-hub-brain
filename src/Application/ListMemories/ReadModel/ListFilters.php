<?php

declare(strict_types=1);

namespace App\Application\ListMemories\ReadModel;

use App\Domain\Memory\Kind;
use DateTimeImmutable;

/** Which memories to list: a kind, and those whose time meets the span (either end open). */
final readonly class ListFilters
{
    public function __construct(public Kind $kind, public ?DateTimeImmutable $from, public ?DateTimeImmutable $to)
    {
    }
}
