<?php

declare(strict_types=1);

namespace App\Domain\ChangeLog;

use Turnout\Pipeline\DomainError;

/** Rows changed by someone else since they were read: nothing was changed; read them again and retry. */
final readonly class ChangedMeanwhile implements DomainError
{
    /** @param list<RowKey> $rows */
    public function __construct(public array $rows)
    {
    }
}
