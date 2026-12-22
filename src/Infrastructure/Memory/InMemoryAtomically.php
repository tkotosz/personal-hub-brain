<?php

declare(strict_types=1);

namespace App\Infrastructure\Memory;

use App\Domain\Intake\Atomically;

/** The work just run, for the tests: the in-memory stores write nothing that needs undoing. */
final class InMemoryAtomically implements Atomically
{
    public function run(callable $work): mixed
    {
        return $work();
    }
}
