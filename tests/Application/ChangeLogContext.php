<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\Shared\Data\Recorded;
use App\Domain\ChangeLog\RecordedAction;
use App\Infrastructure\Memory\InMemoryMemoryStore;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Webmozart\Assert\Assert;

/** What any scenario checks about the change log: the action the last use case recorded, or that it recorded none. */
final class ChangeLogContext implements Context
{
    public function __construct(private readonly InMemoryMemoryStore $store, private readonly LastResult $lastResult)
    {
    }

    #[Then('/^it is recorded as one action by (the owner|Claude|the system): (.+)$/')]
    public function itIsRecordedAsOneAction(string $maker, string $reason): void
    {
        $latest = $this->latest();
        Assert::count($this->store->log(), $this->lastResult->actionsBefore + 1);
        Assert::same($latest->action->actor->value, str_replace('the ', '', strtolower($maker)));
        Assert::same($latest->action->reason, $reason);
    }

    #[Then('it changed :count row(s)')]
    public function itChangedRows(int $count): void
    {
        Assert::count($this->latest()->changes, $count);
    }

    #[Then('nothing is recorded')]
    public function nothingIsRecorded(): void
    {
        Assert::count($this->store->log(), $this->lastResult->actionsBefore);
        if ($this->lastResult->value instanceof Recorded) {
            Assert::null($this->lastResult->value->action);
        }
    }

    private function latest(): RecordedAction
    {
        $log = $this->store->log();
        Assert::notEmpty($log, 'Nothing is recorded');

        return $log[array_key_last($log)];
    }
}
