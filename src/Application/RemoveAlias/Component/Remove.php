<?php

declare(strict_types=1);

namespace App\Application\RemoveAlias\Component;

use App\Application\RemoveAlias\Data\AliasToRecordRemoved;
use App\Application\RemoveAlias\Data\AliasToRemove;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Memories;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\ItemRef;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryStore;
use RuntimeException;

/** The alias a request names, on a memory that is not deleted: a deleted memory's aliases stay as they are. */
final readonly class Remove
{
    public function __construct(private MemoryStore $store, private Memories $memories)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(AliasToRemove $remove): AliasToRecordRemoved|InvalidValue|NotFound|MemoryIsDeleted
    {
        $item = ItemRef::from($remove->alias, 'alias');
        if ($item instanceof InvalidValue) {
            return $item;
        }
        $alias = $this->store->alias($item->mind, $item->id);
        if ($alias === null) {
            return new NotFound('alias', $remove->alias);
        }
        $memory = $this->memories->live($alias->memory()->asString());
        if (!$memory instanceof Memory) {
            return $memory instanceof InvalidValue ? new NotFound('memory', $alias->memory()->asString()) : $memory;
        }

        return new AliasToRecordRemoved(
            $remove->by,
            $alias,
            $memory->ref,
            "remove the alias \"{$alias->name}\" from \"{$memory->title}\"",
        );
    }
}
