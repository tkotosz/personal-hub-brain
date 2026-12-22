<?php

declare(strict_types=1);

namespace App\Application\Shared\Data;

use App\Domain\Memory\Kind;
use App\Domain\Voting\CoreText;
use App\Domain\Voting\VotedMemory;

/** A memory of the core, or close to it: what the core says of it, its votes and its score. */
final readonly class CoreMemory
{
    public function __construct(public VotedMemory $voted, public Kind $kind, public CoreText $text)
    {
    }
}
