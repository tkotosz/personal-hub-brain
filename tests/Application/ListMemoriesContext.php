<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CreateMemory\CreateMemory;
use App\Application\CreateMemory\Data\NewMemory;
use App\Application\ListMemories\Data\MemoriesToList;
use App\Application\ListMemories\ListMemories;
use App\Application\ListMemories\ReadModel\ListedMemory;
use App\Application\ListMemories\ReadModel\MemoryPage;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\Recorded;
use App\Domain\Memory\Maker;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of ListMemories (features/list_memories.feature, and what each agent lists: agents_minds.feature). */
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

    #[When('/^the owner lists all memories(?: by (\w+))?$/')]
    public function theOwnerListsAll(string $order = 'latest'): void
    {
        $this->list(null, order: $order);
    }

    #[When('/^(the owner|Claude|ChatGPT) lists (the owner|\w+)\'s memories$/')]
    public function listsTheMemoriesOf(string $who, string $whose): void
    {
        $this->list(
            null,
            reader: VotesContext::maker($who),
            mind: $whose === 'the owner' ? 'owner' : strtolower($whose),
        );
    }

    #[Then('/^"([^"]+)" is listed with the score (-?\d+\.\d+)$/')]
    public function isListedWithTheScore(string $title, string $score): void
    {
        Assert::same(number_format($this->listed($title)->score, 2), $score);
    }

    #[Then('/^"([^"]+)" is listed with (\d+) links$/')]
    public function isListedWithLinks(string $title, int $links): void
    {
        Assert::same($this->listed($title)->links, $links);
    }

    #[Then('/^the memories listed are ("[^"]+"(?:, "[^"]+")*)$/')]
    public function theMemoriesListedAre(string $titles): void
    {
        Assert::same(implode(', ', array_map(
            static fn (ListedMemory $listed): string => "\"{$listed->memory->title}\"",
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
        ?string $kind,
        ?string $from = null,
        ?string $to = null,
        ?int $first = null,
        ?string $after = null,
        string $order = 'latest',
        Maker $reader = Maker::Owner,
        string $mind = 'owner',
    ): void {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            ListMemories::class,
            new MemoriesToList($reader, $mind, $kind, $from, $to, $order, $first, $after),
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

    private function listed(string $title): ListedMemory
    {
        $listed = array_find(
            $this->page()->memories,
            static fn (ListedMemory $listed): bool => $listed->memory->title === $title,
        );
        Assert::isInstanceOf($listed, ListedMemory::class, "\"{$title}\" is not listed");

        return $listed;
    }

    private function page(): MemoryPage
    {
        Assert::isInstanceOf($this->lastResult->value, MemoryPage::class, print_r($this->lastResult->value, true));

        return $this->lastResult->value;
    }
}
