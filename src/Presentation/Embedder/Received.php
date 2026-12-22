<?php

declare(strict_types=1);

namespace App\Presentation\Embedder;

/**
 * A request read whole from a connection: its method, path and body; or, when it could not be
 * read as one, the status to refuse it with.
 */
final readonly class Received
{
    public function __construct(
        public int $connection,
        public string $method,
        public string $path,
        public string $body,
        public ?int $refusal = null,
    ) {
    }
}
