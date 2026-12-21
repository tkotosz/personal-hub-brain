<?php

declare(strict_types=1);

namespace App\Application\UnlinkMemories\Component;

use App\Application\Shared\Data\LinkToRecord;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Memories;
use App\Application\UnlinkMemories\Data\LinkToRemove;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\ItemRef;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;

/** The link, to remove; a memory at either end may be deleted. */
final readonly class Remove
{
    public function __construct(private MemoryStore $store, private Memories $memories)
    {
    }

    public function __invoke(LinkToRemove $remove): LinkToRecord|InvalidValue|NotFound
    {
        $ref = ItemRef::from($remove->link, 'link');
        if ($ref instanceof InvalidValue) {
            return $ref;
        }
        $link = $this->store->link($ref->mind, $ref->id);
        if ($link === null) {
            return new NotFound('link', $remove->link);
        }

        return LinkToRecord::remove(
            $remove->by,
            "unlink \"{$this->titleOf($link->from)}\" {$link->type->value} \"{$this->titleOf($link->to)}\"",
            $link,
        );
    }

    private function titleOf(MemoryRef $ref): string
    {
        $memory = $this->memories->any($ref->asString());

        return $memory instanceof Memory ? $memory->title : $ref->asString();
    }
}
