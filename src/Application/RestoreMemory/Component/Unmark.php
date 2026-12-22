<?php

declare(strict_types=1);

namespace App\Application\RestoreMemory\Component;

use App\Application\RestoreMemory\Data\MemoryToRestore;
use App\Application\RestoreMemory\Error\MergedAway;
use App\Application\RestoreMemory\Error\NotDeleted;
use App\Application\Shared\Data\MemoryToRecord;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Memories;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Link;
use App\Domain\Memory\LinkType;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use RuntimeException;

/** The deleted memory, no longer marked deleted; not one merged away (it is unmerged instead). */
final readonly class Unmark
{
    public function __construct(private Memories $memories, private MemoryStore $store)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(MemoryToRestore $restore): MemoryToRecord|InvalidValue|NotFound|NotDeleted|MergedAway
    {
        $memory = $this->memories->any($restore->by, $restore->memory);
        if (!$memory instanceof Memory) {
            return $memory;
        }
        if (!$memory->isDeleted()) {
            return new NotDeleted($memory->ref);
        }
        $into = $this->mergedInto($memory->ref);
        if ($into !== null) {
            return new MergedAway($memory->ref, $into);
        }
        $restored = Memory::fromRow([...$memory->toRow(), 'deleted_at' => null]);

        return $restored instanceof InvalidValue
            ? $restored
            : new MemoryToRecord(
                $restore->by,
                "restore {$memory->kind->value} \"{$memory->title}\"",
                $memory,
                $restored,
            );
    }

    /**
     * The memory this one was merged into: the other end of its `merged_into` link.
     *
     * @throws RuntimeException the store is down
     */
    private function mergedInto(MemoryRef $memory): ?MemoryRef
    {
        foreach ($this->store->rowsPointingAt($memory) as $row) {
            $link = $row->table === Table::Links ? $this->store->link($row->mind, $row->id) : null;
            if ($link instanceof Link && $link->type === LinkType::MergedInto && $link->from->equals($memory)) {
                return $link->to;
            }
        }

        return null;
    }
}
