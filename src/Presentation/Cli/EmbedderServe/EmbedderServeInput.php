<?php

declare(strict_types=1);

namespace App\Presentation\Cli\EmbedderServe;

use Symfony\Component\Console\Attribute\Option;

/** `embedder:serve [--listen=0.0.0.0:8090]`, as an object. */
final readonly class EmbedderServeInput
{
    public function __construct(
        #[Option('Where to listen, host:port (port 0: any free one)')] public string $listen = '0.0.0.0:8090',
    ) {
    }
}
