<?php

declare(strict_types=1);

namespace App\Application\RemoveAlias\Component;

use App\Application\RemoveAlias\Data\AliasToRemove;
use App\Application\Shared\Data\ItemToRecord;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Items;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\Alias;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\ItemRef;
use RuntimeException;

/** The alias a request names, on a memory that is not deleted, to remove. */
final readonly class Remove
{
    public function __construct(private Items $items)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(AliasToRemove $remove): ItemToRecord|InvalidValue|NotFound|MemoryIsDeleted
    {
        $alias = $this->items->alias($remove->by, $remove->alias);
        if (!$alias instanceof Alias) {
            return $alias;
        }

        return new ItemToRecord(
            $remove->by,
            "remove the alias \"{$alias->name}\" from \"{$this->items->titleOf($alias->memory())}\"",
            Table::Aliases,
            new ItemRef($alias->mind, $alias->id),
            $alias->memory(),
            $alias->toRow(),
            null,
        );
    }
}
