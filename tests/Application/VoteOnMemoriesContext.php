<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CreateMemory\CreateMemory;
use App\Application\CreateMemory\Data\NewMemory;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\VoteOnMemories\Data\MemoryVote;
use App\Application\VoteOnMemories\Data\VoteCounted;
use App\Application\VoteOnMemories\Data\VotesCast;
use App\Application\VoteOnMemories\Data\VotesToCast;
use App\Application\VoteOnMemories\Error\CantBeInTheCore;
use App\Application\VoteOnMemories\Error\HasVotes;
use App\Application\VoteOnMemories\Error\NotAVoter;
use App\Application\VoteOnMemories\VoteOnMemories;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use App\Domain\Voting\Unfit;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of VoteOnMemories (features/vote_on_memories.feature). */
final class VoteOnMemoriesContext implements Context
{
    /** @var list<string> the memories voted on, as the scenario calls them, in the order asked */
    private array $asked = [];

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly Named $named,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('Claude has the note :title that came from :source')]
    public function claudeHasTheNoteThatCameFrom(string $title, string $source): void
    {
        $made = $this->pipelines->run(CreateMemory::class, new NewMemory(
            new By(Maker::Claude),
            'claude',
            'note',
            $title,
            'read it there',
            originMemory: $this->named->ref($source),
        ));
        Assert::isInstanceOf($made, Recorded::class, 'Setting up failed: ' . print_r($made, true));
        $this->named->name($title, $made->ref);
    }

    #[When('Claude votes on:')]
    public function claudeVotesOn(TableNode $votes): void
    {
        $asked = [];
        foreach ($votes->getHash() as $row) {
            $asked[$row['memory']] = new MemoryVote(
                $this->named->ref($row['memory']),
                $row['vote'] === 'up',
                $row['reason'],
            );
        }
        $this->vote(Maker::Claude, $asked);
    }

    #[When('/^(the owner|Claude|ChatGPT|Gemini|an automation|the brain) votes "([^"]*)" (up|down)$/')]
    public function votes(string $who, string $name, string $vote): void
    {
        $this->vote(VotesContext::maker($who), [$name => new MemoryVote($this->named->ref($name), $vote === 'up')]);
    }

    #[When('/^Claude votes "([^"]*)" up with a reason of (\d+) characters$/')]
    public function claudeVotesWithAReasonOf(string $name, int $length): void
    {
        $this->vote(Maker::Claude, [
            $name => new MemoryVote($this->named->ref($name), true, str_repeat('é', max(0, $length))),
        ]);
    }

    #[When('/^Claude gives "([^"]*)" (\d+) starting votes$/')]
    public function claudeGivesStartingVotes(string $name, int $votes): void
    {
        $this->vote(Maker::Claude, [$name => new MemoryVote($this->named->ref($name), true, null, $votes)]);
    }

    #[When('/^Claude votes "([^"]*)" down with (\d+) starting votes$/')]
    public function claudeVotesDownWithStartingVotes(string $name, int $votes): void
    {
        $this->vote(Maker::Claude, [$name => new MemoryVote($this->named->ref($name), false, null, $votes)]);
    }

    #[When('Claude votes on a memory there is not')]
    public function claudeVotesOnNothing(): void
    {
        $this->vote(Maker::Claude, [
            'none' => new MemoryVote('owner/00000000-0000-7000-8000-000000000000', true),
        ]);
    }

    #[When('/^Claude votes (\d+) times at once$/')]
    public function claudeVotesTimes(int $times): void
    {
        $this->cast(Maker::Claude, $times === 0 ? [] : array_fill(
            0,
            $times,
            new MemoryVote($this->named->ref('The bike'), true),
        ));
    }

    #[Then('the votes that counted are:')]
    public function theVotesThatCountedAre(TableNode $counted): void
    {
        Assert::same(array_map(fn (VoteCounted $vote): array => [
            'memory' => $this->named->nameOf($vote->memory->asString()),
            'score' => number_format($vote->score, 2),
            'in the core' => $vote->inCore ? 'yes' : 'no',
        ], $this->result()->counted), $counted->getHash());
    }

    #[Then('no vote is refused')]
    public function noVoteIsRefused(): void
    {
        Assert::same($this->result()->refused, []);
    }

    #[Then(':name has the score :score')]
    public function hasTheScore(string $name, string $score): void
    {
        $counted = $this->result()->counted;
        Assert::count($counted, 1, print_r($this->result(), true));
        Assert::same($counted[0]->memory->asString(), $this->named->ref($name));
        Assert::same(number_format($counted[0]->score, 2), $score);
    }

    #[Then('/^the vote on "([^"]*)" is refused because (\S+) (.+)$/')]
    public function theVoteIsRefusedForAValue(string $name, string $field, string $problem): void
    {
        $why = $this->refusalOf($name);
        Assert::isInstanceOf($why, InvalidValue::class);
        Assert::same("{$why->field} {$why->problem}", "{$field} {$problem}");
    }

    #[Then('the vote on :name is refused: it has votes already')]
    public function itHasVotes(string $name): void
    {
        $why = $this->refusalOf($name);
        Assert::isInstanceOf($why, HasVotes::class);
        Assert::same($why->memory->asString(), $this->named->ref($name));
    }

    #[Then('the vote on :name is refused: it is deleted')]
    public function itIsDeleted(string $name): void
    {
        Assert::isInstanceOf($this->refusalOf($name), MemoryIsDeleted::class);
    }

    #[Then('the vote is refused: there is no such memory')]
    public function thereIsNoSuchMemory(): void
    {
        Assert::isInstanceOf($this->refusalOf('none'), NotFound::class);
    }

    #[Then('the vote on :name is refused: there is no such memory')]
    public function thereIsNoSuchMemoryAs(string $name): void
    {
        Assert::isInstanceOf($this->refusalOf($name), NotFound::class);
    }

    #[Then('/^the vote on "([^"]*)" is refused: it is (a rule or a skill|from a mail)$/')]
    public function itCantBeInTheCore(string $name, string $what): void
    {
        $why = $this->refusalOf($name);
        Assert::isInstanceOf($why, CantBeInTheCore::class);
        Assert::same($why->memory->asString(), $this->named->ref($name));
        Assert::same($why->why, $what === 'from a mail' ? Unfit::FromMail : Unfit::Guides);
    }

    #[Then('it is refused: only the owner and the agents vote')]
    public function onlyTheOwnerAndClaudeVote(): void
    {
        Assert::isInstanceOf($this->lastResult->value, NotAVoter::class);
    }

    /** @param array<string, MemoryVote> $votes by what the scenario calls the memory */
    private function vote(Maker $maker, array $votes): void
    {
        $this->asked = array_keys($votes);
        $this->cast($maker, array_values($votes));
    }

    /** @param list<MemoryVote> $votes */
    private function cast(Maker $maker, array $votes): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            VoteOnMemories::class,
            new VotesToCast(new By($maker), $votes),
        ));
    }

    private function result(): VotesCast
    {
        $cast = $this->lastResult->value;
        Assert::isInstanceOf($cast, VotesCast::class, print_r($cast, true));

        return $cast;
    }

    /** Why the vote on this memory was refused; no other vote was. */
    private function refusalOf(string $name): object
    {
        $refused = $this->result()->refused;
        Assert::count($refused, 1, print_r($this->result(), true));
        Assert::same($this->asked[$refused[0]->index] ?? null, $name);

        return $refused[0]->why;
    }
}
