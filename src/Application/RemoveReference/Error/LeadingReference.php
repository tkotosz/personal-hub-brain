<?php

declare(strict_types=1);

namespace App\Application\RemoveReference\Error;

use App\Domain\Memory\Kind;
use Turnout\Pipeline\DomainError;

/**
 * The reference by which the memory's leading service finds it (an activity's `hub://activities/`
 * one): it stays, or the service's next change would make the memory again.
 */
final readonly class LeadingReference implements DomainError
{
    public function __construct(public string $address, public Kind $kind, public string $service)
    {
    }

    public function sentence(): string
    {
        return "{$this->address} is how the {$this->service} service finds this {$this->kind->value}: it stays "
            . "(it is marked gone when the {$this->service} service deletes it).";
    }
}
