<?php

declare(strict_types=1);

namespace App\Application\Shared\Error;

use Turnout\Pipeline\DomainError;

/** Only the owner decides what is in force for the agents: they, the automations and the brain itself can't. */
final readonly class OnlyTheOwner implements DomainError
{
}
