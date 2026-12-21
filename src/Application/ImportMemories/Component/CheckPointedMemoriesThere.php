<?php

declare(strict_types=1);

namespace App\Application\ImportMemories\Component;

use App\Application\ImportMemories\Data\ImportPlan;
use App\Application\Shared\Error\NotFound;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use RuntimeException;

/**
 * Every memory the import points at is there, in the import or in the store: the memories' origins
 * and places, the memory each note, alias and reference is on, both ends of each link.
 */
final readonly class CheckPointedMemoriesThere
{
    public function __construct(private MemoryStore $store)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(ImportPlan $plan): ImportPlan|NotFound
    {
        $imported = [];
        foreach ($plan->memories as $memory) {
            $imported[$memory->ref->asString()] = true;
        }
        $pointed = [];
        foreach ($plan->memories as $memory) {
            array_push($pointed, ...ReadRows::pointedAt($memory));
        }
        foreach ([...$plan->notes, ...$plan->aliases, ...$plan->references] as $item) {
            $pointed[] = new MemoryRef($item->mind, $item->memoryId);
        }
        foreach ($plan->links as $link) {
            array_push($pointed, $link->from, $link->to);
        }
        foreach ($pointed as $ref) {
            if (!isset($imported[$ref->asString()]) && $this->store->memory($ref) === null) {
                return new NotFound('memory', $ref->asString());
            }
        }

        return $plan;
    }
}
