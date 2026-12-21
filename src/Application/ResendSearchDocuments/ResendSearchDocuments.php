<?php

declare(strict_types=1);

namespace App\Application\ResendSearchDocuments;

use App\Application\ResendSearchDocuments\Component\SendAll;
use App\Application\ResendSearchDocuments\Data\ReindexRequested;
use App\Application\ResendSearchDocuments\Data\Resent;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case behind `search.reindex.requested`: the owner's memories announced to the search service again. */
final readonly class ResendSearchDocuments
{
    /** @return Pipeline<ReindexRequested, Resent, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ReindexRequested::class, 'Resend search documents')
            ->pipe(SendAll::class);
    }
}
