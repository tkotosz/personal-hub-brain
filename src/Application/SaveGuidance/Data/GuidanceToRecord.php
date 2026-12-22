<?php

declare(strict_types=1);

namespace App\Application\SaveGuidance\Data;

use App\Application\Shared\Data\By;
use App\Application\Shared\Data\ListedGuidance;
use App\Domain\ChangeLog\RowChange;

/** What saving it changes: the memory's and its note's rows (none when they say the same), and what is kept. */
final readonly class GuidanceToRecord
{
    /** @param list<RowChange> $changes */
    public function __construct(
        public By $by,
        public string $reason,
        public array $changes,
        public ListedGuidance $saved,
    ) {
    }
}
