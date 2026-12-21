<?php

declare(strict_types=1);

namespace App\Application\ResendSearchDocuments\Data;

/** The result: how many search documents were announced again; null when the request was not for the brain. */
final readonly class Resent
{
    public function __construct(public ?int $count)
    {
    }
}
