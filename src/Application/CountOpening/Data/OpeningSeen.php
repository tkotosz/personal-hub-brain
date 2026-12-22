<?php

declare(strict_types=1);

namespace App\Application\CountOpening\Data;

/** Whether the opening counted as a vote. */
final readonly class OpeningSeen
{
    public function __construct(public bool $counted)
    {
    }
}
