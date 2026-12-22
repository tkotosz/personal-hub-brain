<?php

declare(strict_types=1);

namespace App\Presentation\Embedder;

/**
 * The requests waiting, each worked on one text at a time: a question before any passage, so a
 * search waits at most for the one text being embedded, never for a batch from the intake; among
 * questions, and among batches, the oldest first.
 */
final class Queue
{
    /** @var list<Pending> */
    private array $waiting = [];

    public function add(Pending $pending): void
    {
        $this->waiting[] = $pending;
    }

    /** The request whose next text is embedded now; null when none waits. */
    public function next(): ?Pending
    {
        foreach ($this->waiting as $pending) {
            if ($pending->role === 'question') {
                return $pending;
            }
        }

        return $this->waiting[0] ?? null;
    }

    public function done(Pending $pending): void
    {
        $this->waiting = array_values(array_filter(
            $this->waiting,
            static fn (Pending $waiting): bool => $waiting !== $pending,
        ));
    }

    public function count(): int
    {
        return count($this->waiting);
    }
}
