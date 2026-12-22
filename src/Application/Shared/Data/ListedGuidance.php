<?php

declare(strict_types=1);

namespace App\Application\Shared\Data;

use App\Domain\Guidance\Guidance;
use App\Domain\Guidance\GuidanceText;

/** A memory that guides the agents, or waits to: what is kept of it, and its text as the memory is now. */
final readonly class ListedGuidance
{
    public function __construct(public Guidance $guidance, public GuidanceText $current)
    {
    }

    /** Whether the memory says something the owner has not approved. */
    public function waits(): bool
    {
        return $this->guidance->approved?->digest() !== $this->current->digest();
    }
}
