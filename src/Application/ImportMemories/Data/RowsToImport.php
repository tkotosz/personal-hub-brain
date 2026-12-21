<?php

declare(strict_types=1);

namespace App\Application\ImportMemories\Data;

use App\Application\Shared\Data\By;

/**
 * Rows to import as they are, in the change log's shape (column → value), ids and makers kept: the
 * memories, then the notes, aliases, references and links on them. With `dryRun` they are only
 * checked.
 */
final readonly class RowsToImport
{
    /**
     * @param list<array<string, mixed>> $memories
     * @param list<array<string, mixed>> $notes
     * @param list<array<string, mixed>> $aliases
     * @param list<array<string, mixed>> $references
     * @param list<array<string, mixed>> $links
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
