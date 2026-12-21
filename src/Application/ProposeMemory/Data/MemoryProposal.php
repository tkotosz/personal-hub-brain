<?php

declare(strict_types=1);

namespace App\Application\ProposeMemory\Data;

/**
 * A record of a hub service proposed as a memory, as the request gives it (null: not given): the
 * proposal's own id (stable across retries), the service and the record's id there, what happened to
 * it (`observed`, `deleted`), its kind and the rest of the candidate. Moments as ISO 8601, the shape
 * as GeoJSON text; the properties, the small copy and the aliases as the request gives them, to be
 * checked: JSON objects and a list of text.
 */
final readonly class MemoryProposal
{
    public function __construct(
        public string $proposalId,
        public string $service,
        public string $recordId,
        public string $change,
        public string $kind,
        public ?string $title = null,
        public ?string $happenedFrom = null,
        public ?string $happenedTo = null,
        public ?string $happenedShape = null,
        public mixed $properties = null,
        public mixed $smallCopy = null,
        public mixed $aliases = null,
        public ?string $evidence = null,
    ) {
    }
}
