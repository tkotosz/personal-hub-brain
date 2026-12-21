<?php

declare(strict_types=1);

namespace App\Application\ImportMemories\Data;

use App\Application\Shared\Data\By;
use App\Domain\Memory\Alias;
use App\Domain\Memory\Link;
use App\Domain\Memory\Memory;
use App\Domain\Memory\Note;
use App\Domain\Memory\Reference;

/** The rows read: memories in an order where each comes after the memories of the import it points at. */
final readonly class ImportPlan
{
    /**
     * @param non-empty-list<Memory> $memories
     * @param list<Note> $notes
     * @param list<Alias> $aliases
     * @param list<Reference> $references
     * @param list<Link> $links
     */
    public function __construct(
        public By $by,
        public array $memories,
        public array $notes,
        public array $aliases,
        public array $references,
        public array $links,
        public bool $dryRun,
    ) {
    }
}
