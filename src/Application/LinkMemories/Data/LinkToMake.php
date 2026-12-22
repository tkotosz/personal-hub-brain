<?php

declare(strict_types=1);

namespace App\Application\LinkMemories\Data;

use App\Application\Shared\Data\By;

/**
 * A link to make from one memory to another (`owner/<id>`, any mind the caller reaches), of a type (related,
 * part_of, replaced_by, came_from, about, with), confirmed unless proposed.
 */
final readonly class LinkToMake
{
    public function __construct(
        public By $by,
        public string $from,
        public string $to,
        public string $type,
        public string $status = 'confirmed',
    ) {
    }
}
