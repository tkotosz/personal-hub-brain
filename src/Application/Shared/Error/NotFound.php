<?php

declare(strict_types=1);

namespace App\Application\Shared\Error;

use Turnout\Pipeline\DomainError;

/** No memory, note, reference, alias, link or action of this id. */
final readonly class NotFound implements DomainError
{
    public function __construct(public string $what, public string $ref)
    {
    }
}
