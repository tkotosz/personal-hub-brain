<?php

declare(strict_types=1);

namespace App\Presentation\Embedder;

/** Where the embedder listens: `host:port` (`0.0.0.0:8090` in its container). */
final readonly class ServeOrders
{
    public function __construct(public string $address)
    {
    }
}
