<?php

declare(strict_types=1);

namespace App\Application\Shared\Data;

use App\Domain\ChangeLog\Table;
use App\Domain\Memory\ItemRef;
use App\Domain\Memory\MemoryRef;

/**
 * A note, reference, alias or link to add, change or remove: its row before (none when added) and
 * after (none when removed), and the memory it belongs to. When both are the same, nothing is recorded.
 */
final readonly class ItemToRecord
{
    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     */
    public function __construct(
        public By $by,
        public string $reason,
        public Table $table,
        public ItemRef $item,
        public MemoryRef $memory,
        public ?array $before,
        public ?array $after,
    ) {
    }
}
