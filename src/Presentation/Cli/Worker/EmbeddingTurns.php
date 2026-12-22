<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Worker;

/**
 * When the worker embeds: after every round while stale vectors wait (the next round at once), and
 * not again for a while after the embedder did not answer, so a service that is down is asked once
 * a minute, not every two seconds, and said so once, not every time.
 */
final class EmbeddingTurns
{
    private int $notBefore = 0;

    private bool $down = false;

    private bool $more = false;

    /** @param positive-int $retryAfter seconds to wait after the embedder did not answer */
    public function __construct(private readonly int $retryAfter)
    {
    }

    public function itsTurn(): bool
    {
        return time() >= $this->notBefore;
    }

    /** A batch was embedded; `$more`: more stale vectors wait. */
    public function done(bool $more): void
    {
        $this->down = false;
        $this->more = $more;
    }

    /** The embedder did not answer: whether this is the first time since it last did. */
    public function notAnswering(): bool
    {
        $first = !$this->down;
        $this->down = true;
        $this->more = false;
        $this->notBefore = time() + $this->retryAfter;

        return $first;
    }

    /** Whether the round should not wait: more stale vectors are waiting. */
    public function more(): bool
    {
        return $this->more;
    }
}
