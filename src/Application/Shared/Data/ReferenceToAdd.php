<?php

declare(strict_types=1);

namespace App\Application\Shared\Data;

/** A reference to add to a memory (`owner/<id>`): the address and the small copy of what recall needs. */
final readonly class ReferenceToAdd
{
    /** @param array<mixed> $smallCopy */
    public function __construct(
        public By $by,
        public string $memory,
        public string $address,
        public array $smallCopy = [],
    ) {
    }
}
