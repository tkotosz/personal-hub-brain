<?php

declare(strict_types=1);

namespace App\Domain\Memory;

/** A record of a hub service, as an address names it (`hub://<service>/<id>`, or `hub://<service>/<type>/<id>`). */
final readonly class HubRecord
{
    private const string SCHEME = 'hub://';

    private function __construct(public string $service, public string $id)
    {
    }

    /** The record an address names; none for any other address. */
    public static function at(string $address): ?self
    {
        if (!str_starts_with($address, self::SCHEME)) {
            return null;
        }
        $parts = explode('/', substr($address, strlen(self::SCHEME)));
        $service = $parts[0];
        $id = $parts[count($parts) - 1];

        return count($parts) > 1 && $service !== '' && $id !== '' ? new self($service, $id) : null;
    }
}
