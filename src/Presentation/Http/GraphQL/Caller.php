<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\Shared\Data\By;
use App\Domain\Memory\Maker;

/**
 * Who asks: the client the gateways name in `x-hub-client`, never an argument of the request.
 * `claude`, `chatgpt`, `gemini` and `muse` are the agents, `automations` the automations service; `admin-app`,
 * an unknown client or none is the owner (the owner, client unknown). The brain checks no tokens: it trusts
 * the platform network, where only the gateways and the automations app call admin subgraphs.
 */
final readonly class Caller
{
    /** By whoever the client is, from where (`context`) and why (`reason`), as the input says. */
    public function by(Client $client, ?string $context, ?string $reason): By
    {
        return new By($this->maker($client), $context, $reason);
    }

    /** Whoever the client is, for what is only read: it decides which minds are read. */
    public function maker(Client $client): Maker
    {
        return match ($client->name) {
            'claude' => Maker::Claude,
            'chatgpt' => Maker::ChatGpt,
            'gemini' => Maker::Gemini,
            'muse' => Maker::Muse,
            'automations' => Maker::Automations,
            default => Maker::Owner,
        };
    }

    /**
     * As `by()`, for what only the owner may do: only the admin app is the owner here. An unknown client
     * or none is nobody's hand (the system's), so it is refused.
     */
    public function surelyBy(Client $client): By
    {
        $by = $this->by($client, null, null);

        return $by->maker === Maker::Owner && $client->name !== 'admin-app' ? new By(Maker::System) : $by;
    }
}
