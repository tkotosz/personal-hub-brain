<?php

declare(strict_types=1);

namespace App\Application\GetMemory\ReadModel;

use App\Domain\Memory\Kind;
use App\Domain\Memory\Link;
use App\Domain\Memory\MemoryRef;

/** A link of a memory, from it (outgoing) or to it, with the memory at its other end. */
final readonly class LinkedMemory
{
    public function __construct(
        public Link $link,
        public bool $outgoing,
        public MemoryRef $other,
        public Kind $otherKind,
        public string $otherTitle,
        public bool $otherDeleted,
    ) {
    }
}
