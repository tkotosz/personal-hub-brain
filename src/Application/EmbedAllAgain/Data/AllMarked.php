<?php

declare(strict_types=1);

namespace App\Application\EmbedAllAgain\Data;

/** How many memories were marked to embed again. */
final readonly class AllMarked
{
    public function __construct(public int $memories)
    {
    }
}
