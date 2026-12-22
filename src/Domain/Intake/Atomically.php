<?php

declare(strict_types=1);

namespace App\Domain\Intake;

use RuntimeException;

/**
 * Work whose writes stand or fall together: the memory a decision writes and the candidate's new
 * state. Inside work already running atomically (the event handler's), a failing piece is undone
 * alone and the rest can go on, so a candidate can be saved as failed after its write broke.
 */
interface Atomically
{
    /**
     * @template T
     * @param callable(): T $work
     * @return T
     * @throws RuntimeException the store is down; what the work throws is thrown again, after what it wrote is undone
     */
    public function run(callable $work): mixed;
}
