<?php

declare(strict_types=1);

namespace App\Application\AddAlias\Component;

use App\Application\AddAlias\Data\AliasToAdd;
use App\Application\AddAlias\Error\AliasTaken;
use App\Application\Shared\Data\ItemToRecord;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Memories;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\Alias;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\ItemRef;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryStore;

/** The new alias of a memory that is not deleted, a name it doesn't have yet. Other memories may have the same alias. */
final readonly class MakeAlias
{
    public function __construct(private Memories $memories, private MemoryStore $store)
    {
    }

    public function __invoke(AliasToAdd $add): ItemToRecord|InvalidValue|NotFound|MemoryIsDeleted|AliasTaken
    {
        $memory = $this->memories->live($add->by, $add->memory);
        if (!$memory instanceof Memory) {
            return $memory;
        }
        $alias = Alias::fromRow([
            'mind' => $memory->ref->mind->value,
            'id' => $this->store->nextId()->asString(),
            'memory_id' => $memory->ref->id->asString(),
            'alias' => $add->alias,
            'made_by' => $add->by->maker->value,
        ]);
        if ($alias instanceof InvalidValue) {
            return $alias;
        }
        foreach ($this->store->aliasesOf($memory->ref) as $existing) {
            if ($existing->isNamed($alias->name)) {
                return new AliasTaken($alias->name, new ItemRef($existing->mind, $existing->id));
            }
        }

        return new ItemToRecord(
            $add->by,
            "add the alias \"{$alias->name}\" to \"{$memory->title}\"",
            Table::Aliases,
            new ItemRef($alias->mind, $alias->id),
            $memory->ref,
            null,
            $alias->toRow(),
        );
    }
}
