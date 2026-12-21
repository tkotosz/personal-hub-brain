<?php

declare(strict_types=1);

namespace App\Application\GetMemory\ReadModel;

use App\Domain\Memory\Alias;
use App\Domain\Memory\Memory;
use App\Domain\Memory\Note;
use App\Domain\Memory\Reference;

/**
 * One memory with everything it has: its fields, its notes (oldest first), its references (by
 * address) and aliases (by name), its links one step out, both ways, with the memory at each
 * one's other end (oldest first), the memory it happened in (deleted or not), to show by its
 * title, and what happened in it (a place's visits): the latest, not deleted, newest first, and how
 * many there are.
 */
final readonly class MemoryView
{
    /** How many of the memories that happened in it are read with it, the latest first. */
    public const int HAPPENED_HERE = 20;

    /**
     * @param list<Note> $notes
     * @param list<Reference> $references
     * @param list<Alias> $aliases
     * @param list<LinkedMemory> $links
     * @param list<Memory> $happenedHere at most `HAPPENED_HERE`
     */
    public function __construct(
        public Memory $memory,
        public array $notes,
        public array $references,
        public array $aliases,
        public array $links,
        public ?Memory $happenedIn,
        public array $happenedHere,
        public int $happenedHereCount,
    ) {
    }
}
