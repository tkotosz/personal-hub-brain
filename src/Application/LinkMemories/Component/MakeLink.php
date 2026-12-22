<?php

declare(strict_types=1);

namespace App\Application\LinkMemories\Component;

use App\Application\LinkMemories\Data\LinkToMake;
use App\Application\LinkMemories\Error\AlreadyLinked;
use App\Application\LinkMemories\Error\LinkToItself;
use App\Application\Shared\Data\ItemToRecord;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Memories;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\ItemRef;
use App\Domain\Memory\Link;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Moment;
use App\Domain\Memory\Row;
use Psr\Clock\ClockInterface;

/**
 * The new link between two memories that are not deleted, one not the other, of a type they
 * don't have this way round yet (a mutual type, related, either way round). It is kept in the
 * mind of the memory it starts from. A `merged_into` link only a merge makes.
 */
final readonly class MakeLink
{
    public function __construct(private Memories $memories, private MemoryStore $store, private ClockInterface $clock)
    {
    }

    public function __invoke(
        LinkToMake $make,
    ): ItemToRecord|InvalidValue|NotFound|MemoryIsDeleted|LinkToItself|AlreadyLinked {
        $from = $this->memories->live($make->by, $make->from, 'from');
        if (!$from instanceof Memory) {
            return $from;
        }
        $to = $this->memories->live($make->by, $make->to, 'to');
        if (!$to instanceof Memory) {
            return $to;
        }
        if ($from->ref->equals($to->ref)) {
            return new LinkToItself($from->ref);
        }
        $link = Link::fromRow([
            'mind' => $from->ref->mind->value,
            'id' => $this->store->nextId()->asString(),
            'from_id' => $from->ref->id->asString(),
            ...Row::memoryColumns('to', $to->ref),
            'type' => $make->type,
            'status' => $make->status,
            'made_by' => $make->by->maker->value,
            'made_at' => Moment::write($this->clock->now()),
        ]);
        if ($link instanceof InvalidValue) {
            return $link;
        }
        if ($link->type->isMadeByMerging()) {
            return new InvalidValue('type', '"merged_into" is made by merging two memories, not by hand');
        }
        $existing = $this->store->linkBetween($link->from, $link->to, $link->type)
            ?? ($link->type->isMutual() ? $this->store->linkBetween($link->to, $link->from, $link->type) : null);
        if ($existing !== null) {
            return new AlreadyLinked(new ItemRef($existing->mind, $existing->id));
        }

        return new ItemToRecord(
            $make->by,
            "link \"{$from->title}\" {$link->type->value} \"{$to->title}\"",
            Table::Links,
            new ItemRef($link->mind, $link->id),
            $from->ref,
            null,
            $link->toRow(),
        );
    }
}
