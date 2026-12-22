<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Application\Shared\Data\By;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Domain\Memory\Alias;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\ItemRef;
use App\Domain\Memory\Link;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Note;
use App\Domain\Memory\Reference;
use RuntimeException;

/**
 * Finding the note, reference, alias or link a request names (`owner/<id>`), on a memory that is
 * not deleted: a deleted memory's parts stay as they are until it is restored. What is in a mind the
 * caller doesn't reach, or links to one, is not found.
 */
final readonly class Items
{
    public function __construct(private MemoryStore $store, private Memories $memories)
    {
    }

    /** @throws RuntimeException the store is down */
    public function note(By $by, string $ref): Note|InvalidValue|NotFound|MemoryIsDeleted
    {
        $item = ItemRef::from($ref, 'note_id');
        if ($item instanceof InvalidValue) {
            return $item;
        }
        $note = $by->maker->reaches($item->mind) ? $this->store->note($item->mind, $item->id) : null;

        return $note === null ? new NotFound('note', $ref) : $this->onLiveMemory($by, $note, $note->memory());
    }

    /** @throws RuntimeException the store is down */
    public function reference(By $by, string $ref): Reference|InvalidValue|NotFound|MemoryIsDeleted
    {
        $item = ItemRef::from($ref, 'reference_id');
        if ($item instanceof InvalidValue) {
            return $item;
        }
        $reference = $by->maker->reaches($item->mind) ? $this->store->reference($item->mind, $item->id) : null;

        return $reference === null
            ? new NotFound('reference', $ref)
            : $this->onLiveMemory($by, $reference, $reference->memory());
    }

    /** @throws RuntimeException the store is down */
    public function alias(By $by, string $ref): Alias|InvalidValue|NotFound|MemoryIsDeleted
    {
        $item = ItemRef::from($ref, 'alias_id');
        if ($item instanceof InvalidValue) {
            return $item;
        }
        $alias = $by->maker->reaches($item->mind) ? $this->store->alias($item->mind, $item->id) : null;

        return $alias === null ? new NotFound('alias', $ref) : $this->onLiveMemory($by, $alias, $alias->memory());
    }

    /** @throws RuntimeException the store is down */
    public function link(By $by, string $ref): Link|InvalidValue|NotFound|MemoryIsDeleted
    {
        $item = ItemRef::from($ref, 'link_id');
        if ($item instanceof InvalidValue) {
            return $item;
        }
        $link = $by->maker->reaches($item->mind) ? $this->store->link($item->mind, $item->id) : null;
        if ($link !== null && !$by->maker->reaches($link->to->mind)) {
            return new NotFound('link', $ref);
        }

        return $link === null ? new NotFound('link', $ref) : $this->onLiveMemory($by, $link, $link->from);
    }

    /**
     * The title of the memory an item is on, for the reason of an action that changes the item.
     *
     * @throws RuntimeException the store is down
     */
    public function titleOf(MemoryRef $memory): string
    {
        return $this->store->memory($memory)->title ?? $memory->asString();
    }

    /**
     * @template T of object
     * @param T $item
     * @return T|NotFound|MemoryIsDeleted
     * @throws RuntimeException the store is down
     */
    private function onLiveMemory(By $by, object $item, MemoryRef $memory): object
    {
        $found = $this->memories->live($by, $memory->asString());

        if ($found instanceof InvalidValue) {
            return new NotFound('memory', $memory->asString());
        }

        return $found instanceof Memory ? $item : $found;
    }
}
