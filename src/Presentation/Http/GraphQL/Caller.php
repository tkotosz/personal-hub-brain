<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\Shared\Data\By;
use App\Domain\Memory\Maker;

/**
 * Who asks for a change: the caller the gateways name, never an argument of the request. Until
 * the gateways forward the calling client, every call reaches the service as the owner's.
 */
final readonly class Caller
{
    /** By whoever calls, from where (`context`) and why (`reason`), as the input says. */
    public function by(?string $context, ?string $reason): By
    {
        return new By(Maker::Owner, $context, $reason);
    }
}
