<?php

declare(strict_types=1);

namespace App\Application\Shared\Data;

use App\Domain\Memory\Maker;

/**
 * Who asks for a change, from where ("the phone", "Claude Code on the server") and why. The
 * change log keeps all three with the action; without a reason the use case's own is kept. Who it
 * is comes from the caller the gateways name, never from the request's arguments.
 */
final readonly class By
{
    public function __construct(public Maker $maker, public ?string $context = null, public ?string $reason = null)
    {
    }
}
