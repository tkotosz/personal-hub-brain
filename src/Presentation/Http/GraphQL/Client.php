<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

/**
 * The client a request comes from, as the gateways name it in the `x-hub-client` header
 * (`admin-app`, `claude`, `automations`). It travels with the request (as the GraphQL context),
 * never on a shared service: one process serves many requests.
 */
final readonly class Client
{
    private function __construct(public ?string $name)
    {
    }

    /** The client the header names; an empty or missing header names none. */
    public static function named(?string $header): self
    {
        $name = trim($header ?? '');

        return new self($name === '' ? null : $name);
    }
}
