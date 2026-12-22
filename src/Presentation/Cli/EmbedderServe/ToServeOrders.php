<?php

declare(strict_types=1);

namespace App\Presentation\Cli\EmbedderServe;

use App\Presentation\Embedder\ServeOrders;

/** The command line read into the embedder's orders. */
final readonly class ToServeOrders
{
    public function __invoke(EmbedderServeInput $input): ServeOrders
    {
        return new ServeOrders($input->listen);
    }
}
