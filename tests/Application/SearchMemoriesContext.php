<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CreateMemory\CreateMemory;
use App\Application\CreateMemory\Data\NewMemory;
use App\Application\SearchMemories\Data\SearchCard;
use App\Application\SearchMemories\Data\SearchQuery;
use App\Application\SearchMemories\Data\SearchResults;
use App\Application\SearchMemories\ReadModel\SearchBranch;
use App\Application\SearchMemories\SearchMemories;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\Recorded;
use App\Domain\Memory\Maker;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use RuntimeException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of SearchMemories (features/search_memories.feature): searches, and the cards they give. */
final class SearchMemoriesContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly LastResult $lastResult,
        private readonly Named $named,
    ) {
    }

    #[Given('the owner has a :kind called :title that happened on :moment')]
    public function theOwnerHasOneThatHappened(string $kind, string $title, string $moment): void
    {
        $this->made(new NewMemory(
            new By(Maker::Owner),
            'owner',
            $kind,
            $title,
            'the owner said so',
            happenedFrom: $moment,
            happenedTo: $moment,
        ));
    }

    #[Given('the owner has a :kind called :title with the evidence :evidence')]
    public function theOwnerHasOneWithEvidence(string $kind, string $title, string $evidence): void
    {
        $this->made(new NewMemory(
            new By(Maker::Owner),
            'owner',
            $kind,
            $title,
            'the owner said so',
            evidence: $evidence,
        ));
    }

    #[When('/^the owner searches for "([^"]*)"(?: (in Claude\'s mind|in both minds))?(, deleted ones too)?$/')]
    public function theOwnerSearches(string $words, string $mind = '', string $deleted = ''): void
    {
        $this->search($words, mind: match ($mind) {
            'in Claude\'s mind' => 'claude',
            'in both minds' => 'both',
            default => 'owner',
        }, deleted: $deleted !== '');
    }

    #[When('/^the owner searches for "([^"]*)" among (\w+)s$/')]
    public function theOwnerSearchesAmong(string $words, string $kind): void
    {
        $this->search($words, kind: $kind);
    }

    #[When('the owner searches for :words that happened between :from and :to')]
    public function theOwnerSearchesBetween(string $words, string $from, string $to): void
    {
        $this->search($words, from: $from, to: $to);
    }

    #[When('/^the owner searches for "([^"]*)", at most (\d+)$/')]
    public function theOwnerSearchesAtMost(string $words, int $most): void
    {
        $this->search($words, most: $most);
    }

    #[Then('/^the search finds ("[^"]+"(?:, "[^"]+")*)$/')]
    public function theSearchFinds(string $titles): void
    {
        Assert::same(implode(', ', array_map(
            static fn (SearchCard $card): string => "\"{$card->title}\"",
            $this->results()->cards,
        )), $titles);
    }

    #[Then('the search finds nothing')]
    public function theSearchFindsNothing(): void
    {
        Assert::same($this->results()->cards, []);
        Assert::same($this->results()->total, 0);
    }

    #[Then('the search finds :count of :total')]
    public function theSearchFindsOf(int $count, int $total): void
    {
        Assert::count($this->results()->cards, $count);
        Assert::same($this->results()->total, $total);
    }

    #[Then('/^"([^"]+)" matched in (the title|a note|its evidence|its meaning|the alias "[^"]+")$/')]
    public function matchedIn(string $title, string $where): void
    {
        $expected = match (true) {
            $where === 'the title' => 'title',
            $where === 'a note' => 'a note',
            $where === 'its evidence' => 'its evidence',
            $where === 'its meaning' => 'its meaning',
            default => 'alias ' . substr($where, strlen('the alias ')),
        };
        Assert::same($this->card($title)->matchedIn, [$expected]);
    }

    #[Then('/^"([^"]+)" was found by (its meaning only|words only|words and by its meaning)$/')]
    public function wasFoundBy(string $title, string $how): void
    {
        $branches = array_map(
            static fn (SearchBranch $branch): string => $branch->value,
            $this->card($title)->foundBy,
        );
        $byMeaning = in_array(SearchBranch::Meaning->value, $branches, true);
        $byWords = array_diff($branches, [SearchBranch::Meaning->value]) !== [];
        Assert::same([$byWords, $byMeaning], match ($how) {
            'its meaning only' => [false, true],
            'words only' => [true, false],
            default => [true, true],
        });
    }

    #[Then('the search says it skipped meaning')]
    public function theSearchSaysItSkippedMeaning(): void
    {
        Assert::true($this->results()->meaningSkipped);
    }

    #[Then('the search did not skip meaning')]
    public function theSearchDidNotSkipMeaning(): void
    {
        Assert::false($this->results()->meaningSkipped);
    }

    private function made(NewMemory $memory): void
    {
        $made = $this->pipelines->run(CreateMemory::class, $memory);
        Assert::isInstanceOf($made, Recorded::class, 'Setting up failed: ' . get_debug_type($made));
        $this->named->name($memory->title, $made->ref);
    }

    private function card(string $title): SearchCard
    {
        foreach ($this->results()->cards as $card) {
            if ($card->title === $title) {
                return $card;
            }
        }

        throw new RuntimeException("The search found no \"{$title}\"");
    }

    private function results(): SearchResults
    {
        $results = $this->lastResult->value;
        Assert::isInstanceOf($results, SearchResults::class, 'Not search results: ' . get_debug_type($results));

        return $results;
    }

    private function search(
        string $words,
        ?string $kind = null,
        string $mind = 'owner',
        ?string $from = null,
        ?string $to = null,
        bool $deleted = false,
        ?int $most = null,
    ): void {
        $query = new SearchQuery(Maker::Owner, $words, $kind, $mind, $from, $to, $deleted, $most);
        ($this->run)(fn (): mixed => $this->pipelines->run(SearchMemories::class, $query));
    }
}
