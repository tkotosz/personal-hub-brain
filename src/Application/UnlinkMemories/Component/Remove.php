<?php

declare(strict_types=1);

namespace App\Application\UnlinkMemories\Component;

use App\Application\Shared\Data\ItemToRecord;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Items;
use App\Application\UnlinkMemories\Data\LinkToRemove;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\ItemRef;
use App\Domain\Memory\Link;
use RuntimeException;

/** The link, to remove, from a memory that is not deleted; the memories at its ends stay. */
final readonly class Remove
{
    public function __construct(private Items $items)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(LinkToRemove $remove): ItemToRecord|InvalidValue|NotFound|MemoryIsDeleted
    {
        $link = $this->items->link($remove->by, $remove->link);
        if (!$link instanceof Link) {
            return $link;
        }

        return new ItemToRecord(
            $remove->by,
            "unlink \"{$this->items->titleOf($link->from)}\" {$link->type->value} "
            . "\"{$this->items->titleOf($link->to)}\"",
            Table::Links,
            new ItemRef($link->mind, $link->id),
            $link->from,
            $link->toRow(),
            null,
        );
    }
}
