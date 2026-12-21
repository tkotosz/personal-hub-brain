<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Infrastructure\Memory\InMemoryMemoryStore;
use Closure;

/**
 * Runs the use case of a scenario's `When`: what it gave goes into LastResult, with how many
 * actions the change log had before it ran, and how many announcements the store had made, so a
 * `Then` can tell whether it recorded or announced anything.
 */
final readonly class Run
{
    public function __construct(private LastResult $lastResult, private InMemoryMemoryStore $store)
    {
    }

    /** @param Closure(): mixed $useCase runs the use case (`Pipelines::run()`) and gives what it gave */
    public function __invoke(Closure $useCase): void
    {
        $this->lastResult->actionsBefore = count($this->store->log());
        $this->lastResult->announcedBefore = count($this->store->announced());
        $this->lastResult->value = $useCase();
    }
}
