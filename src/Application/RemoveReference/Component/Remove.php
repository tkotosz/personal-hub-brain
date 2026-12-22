<?php

declare(strict_types=1);

namespace App\Application\RemoveReference\Component;

use App\Application\RemoveReference\Data\ReferenceToRemove;
use App\Application\RemoveReference\Error\LeadingReference;
use App\Application\Shared\Data\ItemToRecord;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Items;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\ItemRef;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Reference;
use RuntimeException;

/**
 * The reference, to remove (the change log keeps it, so undo brings it back); never the one by
 * which the memory's leading service finds it.
 */
final readonly class Remove
{
    public function __construct(private Items $items, private MemoryStore $store)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(
        ReferenceToRemove $remove,
    ): ItemToRecord|InvalidValue|NotFound|MemoryIsDeleted|LeadingReference {
        $reference = $this->items->reference($remove->by, $remove->reference);
        if (!$reference instanceof Reference) {
            return $reference;
        }
        $kind = $this->store->memory($reference->memory())?->kind;
        $service = $kind?->leadingService();
        if ($kind !== null && $service !== null && $reference->isOf($service)) {
            return new LeadingReference($reference->address, $kind, $service);
        }

        return new ItemToRecord(
            $remove->by,
            "remove the reference {$reference->address} from \"{$this->items->titleOf($reference->memory())}\"",
            Table::References,
            new ItemRef($reference->mind, $reference->id),
            $reference->memory(),
            $reference->toRow(),
            null,
        );
    }
}
