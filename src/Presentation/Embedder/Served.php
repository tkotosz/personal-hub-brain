<?php

declare(strict_types=1);

namespace App\Presentation\Embedder;

/** How many texts the embedder made vectors for before it stopped, as asked. */
final readonly class Served
{
    public function __construct(public int $texts)
    {
    }
}
