<?php

declare(strict_types=1);

namespace App\Application\CreateMemory\Data;

use App\Application\Shared\Data\By;

/**
 * A memory to create: who asks, its mind, kind, title and origin, and any of the rest (null: not
 * given). Memories pointed at are written `owner/<id>`, moments as ISO 8601, shapes as GeoJSON
 * text; the properties as the request gives them, to be checked: a JSON object.
 */
final readonly class NewMemory
{
    public function __construct(
        public By $by,
        public string $mind,
        public string $kind,
        public string $title,
        public string $origin,
        public ?string $originMemory = null,
        public ?string $evidence = null,
        public ?string $why = null,
        public ?string $appliesWhen = null,
        public ?string $happenedFrom = null,
        public ?string $happenedTo = null,
        public ?string $happenedIn = null,
        public ?string $happenedShape = null,
        public ?string $recordedIn = null,
        public ?string $recordedShape = null,
        public mixed $properties = [],
    ) {
    }
}
