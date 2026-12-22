<?php

declare(strict_types=1);

namespace App\Application\ImportMemories\Component;

use App\Application\ImportMemories\Data\ImportPlan;
use App\Application\ImportMemories\Error\AlreadyTaken;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Mind;
use RuntimeException;

/**
 * Nothing the import adds is there already, or in the import twice: no memory, note, alias,
 * reference or link of its id, no reference's address (in any mind), no alias's name on its
 * memory (whatever the letters' case).
 */
final readonly class CheckNothingTaken
{
    public function __construct(private MemoryStore $store)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(ImportPlan $plan): ImportPlan|AlreadyTaken
    {
        $seen = [];
        $taken = static function (string $what, string $ref) use (&$seen): ?AlreadyTaken {
            if (isset($seen["{$what} {$ref}"])) {
                return new AlreadyTaken($what, $ref);
            }
            $seen["{$what} {$ref}"] = true;

            return null;
        };
        foreach ($plan->memories as $memory) {
            $ref = $memory->ref->asString();
            $problem = $taken('memory', $ref)
                ?? ($this->store->memory($memory->ref) === null ? null : new AlreadyTaken('memory', $ref));
            if ($problem !== null) {
                return $problem;
            }
        }
        foreach ($plan->notes as $note) {
            $ref = "{$note->mind->value}/{$note->id->asString()}";
            $problem = $taken('note', $ref)
                ?? ($this->store->note($note->mind, $note->id) === null ? null : new AlreadyTaken('note', $ref));
            if ($problem !== null) {
                return $problem;
            }
        }
        foreach ($plan->aliases as $alias) {
            $ref = "{$alias->mind->value}/{$alias->id->asString()}";
            $name = "{$alias->mind->value}/{$alias->memoryId->asString()} " . mb_strtolower($alias->name);
            $problem = $taken('alias', $ref)
                ?? $taken('alias name', $name)
                ?? ($this->store->alias($alias->mind, $alias->id) === null ? null : new AlreadyTaken('alias', $ref));
            if ($problem !== null) {
                return $problem;
            }
        }
        foreach ($plan->references as $reference) {
            $ref = "{$reference->mind->value}/{$reference->id->asString()}";
            $problem = $taken('reference', $ref)
                ?? $taken('address', $reference->address)
                ?? ($this->store->reference($reference->mind, $reference->id) === null
                    ? null : new AlreadyTaken('reference', $ref))
                ?? ($this->store->referenceAt($reference->address, Mind::cases()) === null
                    ? null : new AlreadyTaken('address', $reference->address));
            if ($problem !== null) {
                return $problem;
            }
        }
        foreach ($plan->links as $link) {
            $ref = "{$link->mind->value}/{$link->id->asString()}";
            $problem = $taken('link', $ref)
                ?? ($this->store->link($link->mind, $link->id) === null ? null : new AlreadyTaken('link', $ref));
            if ($problem !== null) {
                return $problem;
            }
        }

        return $plan;
    }
}
