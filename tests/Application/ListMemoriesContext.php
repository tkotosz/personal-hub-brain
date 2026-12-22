<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CreateMemory\CreateMemory;
use App\Application\CreateMemory\Data\NewMemory;
use App\Application\ListMemories\Data\MemoriesToList;
use App\Application\ListMemories\ListMemories;
use App\Application\ListMemories\ReadModel\MemoryPage;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\Recorded;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Memory;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of ListMemories (features/list_memories.feature). */
final class ListMemoriesContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly LastResult $lastResult,
        private readonly Named $named,
    ) {
    }

    #[Given('the owner has a coupon called :title valid from :from to :to')]
    public function theOwnerHasACoupon(string $title, string $from, string $to): void
    {
        $this->make('coupon', $title, $from, $to);
    }

    #[Given('the owner has :count topics')]
    public function theOwnerHasTopics(int $count): void
    {
        foreach (range(1, $count) as $number) {
            $this->make('topic', "Topic {$number}", null, null);
        }
    }

    #[When('/^the owner lists the (coupon|note|topic|recipe)s(?: from "([^"]+)")?(?: to "([^"]+)")?$/')]
    public function theOwnerLists(string $kind, string $from = '', string $to = ''): void
    {
        $this->list($kind, $from === '' ? null : $from, $to === '' ? null : $to);
    }

    #[When('/^the owner lists the first (\\d+) (coupon|topic)s(?: after "([^"]+)")?$/')]
    public function theOwnerListsTheFirst(int $first, string $kind, string $after = ''): void
    {
        $this->list(
            $kind,
            first: $first,
            after: $after === '' ? null : $this->named->memory($after)->id->asString(),
        );
    }

    #[When('the owner lists the coupons after something that is no memory')]
    public function theOwnerListsAfterNoMemory(): void
    {
        $this->list('coupon', after: 'not a memory');
    }

    #[Then('/^the memories listed are ("[^"]+"(?:, "[^"]+")*)$/')]
    public function theMemoriesListedAre(string $titles): void
    {
        Assert::same(implode(', ', array_map(
            static fn (Memory $memory): string => "\"{$memory->title}\"",
            $this->page()->memories,
        )), $titles);
    }

    #[Then(':count memories are listed')]
    public function memoriesAreListed(int $count): void
    {
        Assert::count($this->page()->memories, $count);
    }

    #[Then(':count memories match in all')]
    public function memoriesMatchInAll(int $count): void
    {
        Assert::same($this->page()->total, $count);
    }

    #[Then('there are more memories after them')]
    public function thereAreMore(): void
    {
        Assert::true($this->page()->hasNextPage);
    }

    #[Then('there are no more memories after them')]
    public function thereAreNoMore(): void
    {
        Assert::false($this->page()->hasNextPage);
    }

    private function list(
        string $kind,
        ?string $from = null,
        ?string $to = null,
        ?int $first = null,
        ?string $after = null,
    ): void {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            ListMemories::class,
            new MemoriesToList($kind, $from, $to, $first, $after),
        ));
    }

    private function make(string $kind, string $title, ?string $from, ?string $to): void
    {
        $made = $this->pipelines->run(CreateMemory::class, new NewMemory(
            new By(Maker::Owner),
            'owner',
            $kind,
            $title,
            'the owner said so',
            happenedFrom: $from,
            happenedTo: $to,
        ));
        Assert::isInstanceOf($made, Recorded::class, 'Setting up failed: ' . print_r($made, true));
        $this->named->name($title, $made->ref);
    }

    private function page(): MemoryPage
    {
        Assert::isInstanceOf($this->lastResult->value, MemoryPage::class, print_r($this->lastResult->value, true));

        return $this->lastResult->value;
    }
}
