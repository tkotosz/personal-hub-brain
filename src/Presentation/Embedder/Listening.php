<?php

declare(strict_types=1);

namespace App\Presentation\Embedder;

use Turnout\Pipeline\Report;

/** Reported once the model is loaded and the embedder listens: where, and the model version it serves. */
final readonly class Listening implements Report
{
    public function __construct(public string $address, public string $model)
    {
    }
}
