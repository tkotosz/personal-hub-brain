<?php

declare(strict_types=1);

namespace App\Application\Shared\Error;

use App\Domain\Memory\MemoryRef;
use Turnout\Pipeline\DomainError;

/** Another skill has this name, now or as approved: a skill is read by its name. */
final readonly class SkillNameTaken implements DomainError
{
    public function __construct(public string $name, public MemoryRef $existing)
    {
    }
}
