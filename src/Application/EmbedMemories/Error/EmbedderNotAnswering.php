<?php

declare(strict_types=1);

namespace App\Application\EmbedMemories\Error;

use Turnout\Pipeline\DomainError;

/** The embedder did not answer in time: the memories stay stale, and the next try makes their vectors. */
final readonly class EmbedderNotAnswering implements DomainError
{
    public function __construct(public string $why)
    {
    }
}
