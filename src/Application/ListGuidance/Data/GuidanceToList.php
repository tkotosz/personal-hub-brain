<?php

declare(strict_types=1);

namespace App\Application\ListGuidance\Data;

use App\Domain\Guidance\Role;

/** What guides the agents, or waits to: all of it, only one role, only what is called this. */
final readonly class GuidanceToList
{
    public function __construct(public ?Role $role, public ?string $name)
    {
    }
}
