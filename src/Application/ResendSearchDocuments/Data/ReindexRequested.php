<?php

declare(strict_types=1);

namespace App\Application\ResendSearchDocuments\Data;

/** The command, from `search.reindex.requested`: the reindex's id and the services asked (null: every one). */
final readonly class ReindexRequested
{
    /** @param list<string>|null $services */
    public function __construct(public string $reindexId, public ?array $services)
    {
    }
}
