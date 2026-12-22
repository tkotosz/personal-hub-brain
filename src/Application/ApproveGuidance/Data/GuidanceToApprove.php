<?php

declare(strict_types=1);

namespace App\Application\ApproveGuidance\Data;

use App\Application\Shared\Data\By;

/** The text of a memory (`claude/<id>`) to put in force: the one with this digest, which the owner read. */
final readonly class GuidanceToApprove
{
    public function __construct(public By $by, public string $memory, public string $digest)
    {
    }
}
