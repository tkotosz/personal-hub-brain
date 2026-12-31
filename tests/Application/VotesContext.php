<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CountOpening\CountOpening;
use App\Application\CountOpening\Data\MemoryOpened;
use App\Application\CountOpening\Data\OpeningSeen;
use App\Application\CreateMemory\CreateMemory;
use App\Application\CreateMemory\Data\NewMemory;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\Recorded;
use App\Application\VoteOnMemories\Data\MemoryVote;
use App\Application\VoteOnMemories\Data\VotesCast;
use App\Application\VoteOnMemories\Data\VotesToCast;
use App\Application\VoteOnMemories\VoteOnMemories;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Moment;
use App\Domain\Voting\Vote;
use App\Domain\Voting\VoteBook;
use App\Tests\Support\SettableClock;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use DateInterval;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The votes a scenario starts with, and what any scenario checks about them. */
final class VotesContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Named $named,
        private readonly VoteBook $votes,
        private readonly SettableClock $clock,
    ) {
    }

    /** Who a scenario says does something. */
    public static function maker(string $who): Maker
    {
        return match ($who) {
            'the owner' => Maker::Owner,
            'Claude' => Maker::Claude,
            'ChatGPT' => Maker::ChatGpt,
            'Gemini' => Maker::Gemini,
            'Muse' => Maker::Muse,
            'an automation' => Maker::Automations,
            default => Maker::System,
        };
    }

    #[Given('/^(the owner|Claude) has voted "([^"]*)" (up|down)(?: because "([^"]*)")?$/')]
    public function hasVoted(string $who, string $name, string $vote, string $reason = ''): void
    {
        $cast = $this->pipelines->run(VoteOnMemories::class, new VotesToCast(
            new By(self::maker($who)),
            [new MemoryVote($this->named->ref($name), $vote === 'up', $reason)],
        ));
        Assert::isInstanceOf($cast, VotesCast::class, 'Setting up failed: ' . print_r($cast, true));
        Assert::same($cast->refused, [], 'Setting up failed: ' . print_r($cast, true));
    }

    #[Given('Claude has opened :name')]
    public function claudeHasOpened(string $name): void
    {
        $seen = $this->pipelines->run(
            CountOpening::class,
            new MemoryOpened(new By(Maker::Claude), $this->named->ref($name)),
        );
        Assert::isInstanceOf($seen, OpeningSeen::class, 'Setting up failed: ' . print_r($seen, true));
    }

    #[Given('/^Claude has opened "([^"]*)" on (\d+) days in a row$/')]
    public function claudeHasOpenedOnDays(string $name, int $days): void
    {
        for ($i = 0; $i < $days; ++$i) {
            $this->claudeHasOpened($name);
            $this->clock->at(Moment::write($this->clock->now()->add(new DateInterval('P1D'))));
        }
    }

    #[Given('/^(\d+) notes of (\d+) characters have been voted into the core$/')]
    public function notesHaveBeenVotedIn(int $count, int $length): void
    {
        for ($i = 0; $i < $count; ++$i) {
            $title = str_pad("Note {$i} ", $length, 'x');
            $made = $this->pipelines->run(
                CreateMemory::class,
                new NewMemory(new By(Maker::Claude), 'claude', 'note', $title, 'Claude learned it'),
            );
            Assert::isInstanceOf($made, Recorded::class, 'Setting up failed: ' . print_r($made, true));
            $this->named->name($title, $made->ref);
            $this->hasVoted('the owner', $title, 'up');
        }
    }

    #[Then('the votes on :name are:')]
    public function theVotesAre(string $name, TableNode $votes): void
    {
        $on = array_filter(
            $this->votes->since($this->clock->now()->sub(new DateInterval('P1Y'))),
            fn (Vote $vote): bool => $vote->memory->asString() === $this->named->ref($name),
        );
        Assert::same(array_map(static fn (Vote $vote): array => [
            'by' => $vote->by->value,
            'what' => $vote->kind->value,
            'points' => (string) $vote->points,
            'reason' => $vote->reason ?? '',
        ], array_values($on)), $votes->getHash());
    }
}
