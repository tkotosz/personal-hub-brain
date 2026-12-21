<?php

declare(strict_types=1);

namespace App\Application\Shared\Data;

use App\Domain\Memory\Link;

/** A link to add or to remove, with who asks and the reason the log keeps. */
final readonly class LinkToRecord
{
    private function __construct(
        public By $by,
        public string $reason,
        public Link $link,
        public bool $removes,
    ) {
    }

    public static function add(By $by, string $reason, Link $link): self
    {
        return new self($by, $reason, $link, false);
    }

    public static function remove(By $by, string $reason, Link $link): self
    {
        return new self($by, $reason, $link, true);
    }
}
