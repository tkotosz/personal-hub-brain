<?php

declare(strict_types=1);

namespace App\Application\ChangeMemory\Error;

use App\Domain\Memory\Kind;
use Turnout\Pipeline\DomainError;

/**
 * A field the memory's leading service fills was to be changed by the owner or an agent: it follows
 * that service (an activity's title follows the activities service), so it is changed there, or an
 * alias names it.
 */
final readonly class FieldLocked implements DomainError
{
    public function __construct(public string $field, public Kind $kind, public string $service)
    {
    }

    public function sentence(): string
    {
        return "This {$this->kind->value}'s {$this->field} follows the {$this->service} service: change it there"
            . ($this->field === 'title' ? ', or add an alias' : '') . '.';
    }
}
