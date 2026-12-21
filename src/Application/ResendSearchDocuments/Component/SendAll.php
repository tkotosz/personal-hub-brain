<?php

declare(strict_types=1);

namespace App\Application\ResendSearchDocuments\Component;

use App\Application\ResendSearchDocuments\Data\ReindexRequested;
use App\Application\ResendSearchDocuments\Data\Resent;
use App\Domain\Memory\MemoryStore;
use RuntimeException;

/**
 * Every owner memory that is not deleted announced to the search service again, when the request
 * names the brain (or every service), then the reindex answered as completed.
 */
final readonly class SendAll
{
    public const string SERVICE = 'brain';

    public function __construct(private MemoryStore $store)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(ReindexRequested $request): Resent
    {
        if ($request->services !== null && !in_array(self::SERVICE, $request->services, true)) {
            return new Resent(null);
        }

        return new Resent($this->store->resendSearchDocuments($request->reindexId));
    }
}
