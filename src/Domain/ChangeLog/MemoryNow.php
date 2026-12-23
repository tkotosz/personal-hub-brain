<?php

declare(strict_types=1);

namespace App\Domain\ChangeLog;

use App\Domain\Memory\Alias;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Note;
use App\Domain\Memory\Reference;
use RuntimeException;

/** A memory the action touched, as the store keeps it after the change: the memory (none when its row is gone), its notes, aliases and references. */
final readonly class MemoryNow
{
    /**
     * @param list<Note> $notes oldest first
     * @param list<Alias> $aliases
     * @param list<Reference> $references
     */
    public function __construct(
        public MemoryRef $ref,
        public ?Memory $memory,
        public array $notes,
        public array $aliases,
        public array $references,
    ) {
    }

    /** @throws RuntimeException the store is down */
    public static function read(MemoryStore $store, MemoryRef $ref): self
    {
        return new self(
            $ref,
            $store->memory($ref),
            $store->notesOf($ref),
            $store->aliasesOf($ref),
            $store->referencesOf($ref),
        );
    }
}
