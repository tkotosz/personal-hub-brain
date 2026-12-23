<?php

declare(strict_types=1);

namespace App\Application\ListMemories\ReadModel;

use App\Domain\Memory\Kind;
use App\Domain\Memory\Mind;
use DateTimeImmutable;

/** Which memories to list: a mind's, of a kind (`null`: every kind), whose time meets the span (either end open). */
final readonly class ListFilters
{
    public function __construct(
        public Mind $mind,
        public ?Kind $kind,
        public ?DateTimeImmutable $from,
        public ?DateTimeImmutable $to,
    ) {
    }
}
