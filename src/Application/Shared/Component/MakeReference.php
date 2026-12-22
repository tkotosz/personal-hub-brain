<?php

declare(strict_types=1);

namespace App\Application\Shared\Component;

use App\Application\Shared\Data\ItemToRecord;
use App\Application\Shared\Data\ReferenceToAdd;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Error\ReferenceTaken;
use App\Application\Shared\Memories;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\ItemRef;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Moment;
use App\Domain\Memory\Reference;
use Psr\Clock\ClockInterface;

/** The new reference, on a memory that is not deleted, at an address no memory has yet. */
final readonly class MakeReference
{
    public function __construct(private Memories $memories, private MemoryStore $store, private ClockInterface $clock)
    {
    }

    public function __invoke(ReferenceToAdd $add): ItemToRecord|InvalidValue|NotFound|MemoryIsDeleted|ReferenceTaken
    {
        $memory = $this->memories->live($add->by, $add->memory);
        if (!$memory instanceof Memory) {
            return $memory;
        }
        $reference = Reference::fromRow([
            'mind' => $memory->ref->mind->value,
            'id' => $this->store->nextId()->asString(),
            'memory_id' => $memory->ref->id->asString(),
            'address' => $add->address,
            'small_copy' => $add->smallCopy,
            'gone_at' => null,
            'broken_at' => null,
            'made_by' => $add->by->maker->value,
            'added_at' => Moment::write($this->clock->now()),
        ]);
        if ($reference instanceof InvalidValue) {
            return $reference;
        }
        $taken = $this->store->referenceAt($reference->address, $add->by->maker->minds());
        if ($taken !== null) {
            return new ReferenceTaken($reference->address, $taken->memory());
        }

        return new ItemToRecord(
            $add->by,
            "add the reference {$reference->address} to \"{$memory->title}\"",
            Table::References,
            new ItemRef($reference->mind, $reference->id),
            $memory->ref,
            null,
            $reference->toRow(),
        );
    }
}
