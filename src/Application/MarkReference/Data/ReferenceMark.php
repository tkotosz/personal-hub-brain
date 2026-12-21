<?php

declare(strict_types=1);

namespace App\Application\MarkReference\Data;

use App\Application\Shared\Data\By;

/**
 * A reference (`owner/<id>`) to mark: `gone` (the service no longer has it) or `broken` (it no
 * longer opens), since a moment (ISO 8601; now unless given).
 */
final readonly class ReferenceMark
{
    public function __construct(
        public By $by,
        public string $reference,
        public string $mark,
        public ?string $since = null,
    ) {
    }
}
