<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\Shared\Data\Recorded;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryStore;
use Webmozart\Assert\Assert;

/**
 * The memory a scenario calls by its title, as the store keeps it now. A title the scenario has
 * not named yet is the memory the last use case made.
 */
final readonly class Kept
{
    public function __construct(private Named $named, private MemoryStore $store, private LastResult $lastResult)
    {
    }

    public function memory(string $title): Memory
    {
        if (!$this->named->has($title) && $this->lastResult->value instanceof Recorded) {
            $this->named->name($title, $this->lastResult->value->ref);
        }
        $memory = $this->store->memory($this->named->memory($title));
        Assert::notNull($memory, "There is no memory \"{$title}\"");

        return $memory;
    }
}
