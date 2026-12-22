<?php

declare(strict_types=1);

namespace App\Domain\Guidance;

use App\Domain\Memory\MemoryRef;
use RuntimeException;

/**
 * Which memories guide the agents, with the text the owner approved. Not in the change log: undoing an
 * action never changes what is in force. It can be down, as a database can: that throws.
 */
interface GuidanceBook
{
    /**
     * Every one, waiting or in force, the first asked for first; those whose memory is deleted too.
     *
     * @return list<Guidance>
     * @throws RuntimeException
     */
    public function all(): array;

    /** @throws RuntimeException */
    public function of(MemoryRef $memory): ?Guidance;

    /**
     * Keeps it, in place of what was kept for its memory.
     *
     * @throws RuntimeException
     */
    public function keep(Guidance $guidance): void;

    /**
     * The memory no longer guides; the memory itself stays. Nothing happens when it did not.
     *
     * @throws RuntimeException
     */
    public function remove(MemoryRef $memory): void;
}
