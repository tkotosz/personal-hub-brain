<?php

declare(strict_types=1);

namespace App\Application\RemoveGuidance;

use App\Application\RemoveGuidance\Component\Remove;
use App\Application\RemoveGuidance\Data\GuidanceRemoved;
use App\Application\RemoveGuidance\Data\GuidanceToRemove;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Error\OnlyTheOwner;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The owner takes a core memory or a skill out of force, or refuses one that waits. */
final readonly class RemoveGuidance
{
    /** @return Pipeline<GuidanceToRemove, GuidanceRemoved, OnlyTheOwner|InvalidValue|NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(GuidanceToRemove::class, 'Remove guidance')
            ->pipe(Remove::class);
    }
}
