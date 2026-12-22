<?php

declare(strict_types=1);

namespace App\Application\SaveGuidance\Error;

use App\Domain\Guidance\Guidance;
use Turnout\Pipeline\DomainError;

/** The memory guides, or waits to, in the other role: the owner removes it from there first. */
final readonly class HasAnotherRole implements DomainError
{
    public function __construct(public Guidance $guidance)
    {
    }
}
