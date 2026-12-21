<?php

declare(strict_types=1);

namespace App\Application\SearchMemories\ReadModel;

use App\Domain\Memory\Kind;
use App\Domain\Memory\Mind;
use DateTimeImmutable;

/** The search's words and filters, checked: the minds to look in, a kind, a span, deleted ones too, how many. */
final readonly class SearchFilters
{
    /**
     * @param non-empty-list<Mind> $minds
     * @param int<1, max> $most
     */
    public function __construct(
        public string $words,
        public array $minds,
        public ?Kind $kind,
        public ?DateTimeImmutable $from,
        public ?DateTimeImmutable $to,
        public bool $deleted,
        public int $most,
    ) {
    }
}
