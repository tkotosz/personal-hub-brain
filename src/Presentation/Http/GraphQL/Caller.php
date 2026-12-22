<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\Shared\Data\By;
use App\Domain\Memory\Maker;

/**
 * Who asks for a change: the client the gateways name in `x-hub-client`, never an argument of the
 * request. `claude` is Claude's, `automations` the automations service's; `admin-app`, an unknown
 * client or none is the owner's (the owner, client unknown). The brain checks no tokens: it trusts
 * the platform network, where only the gateways and the automations app call admin subgraphs.
 */
final readonly class Caller
{
    /** By whoever the client is, from where (`context`) and why (`reason`), as the input says. */
    public function by(Client $client, ?string $context, ?string $reason): By
    {
        $maker = match ($client->name) {
            'claude' => Maker::Claude,
            'automations' => Maker::Automations,
            default => Maker::Owner,
        };

        return new By($maker, $context, $reason);
    }

    /**
     * As `by()`, for what only the owner may do: only the admin app is the owner here. An unknown client
     * or none is nobody's hand (the system's), so it is refused.
     */
    public function surelyBy(Client $client): By
    {
        return $client->name === 'admin-app' || $client->name === 'claude' || $client->name === 'automations'
            ? $this->by($client, null, null)
            : new By(Maker::System);
    }
}
