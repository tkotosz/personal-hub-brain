<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AddAlias\AddAlias;
use App\Application\AddAlias\Data\AliasToAdd;
use App\Application\AddNote\AddNote;
use App\Application\AddNote\Data\NoteToAdd;
use App\Application\AddReference\AddReference;
use App\Application\CreateMemory\CreateMemory;
use App\Application\CreateMemory\Data\NewMemory;
use App\Application\DeleteMemory\Data\MemoryToDelete;
use App\Application\DeleteMemory\DeleteMemory;
use App\Application\LinkMemories\Data\LinkToMake;
use App\Application\LinkMemories\LinkMemories;
use App\Application\MergeMemories\Data\MemoriesToMerge;
use App\Application\MergeMemories\Data\Merged;
use App\Application\MergeMemories\MergeMemories;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Data\ReferenceToAdd;
use App\Domain\Memory\Maker;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Closure;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/**
 * Memories a scenario starts with, named by their titles, and what any scenario checks about a
 * memory. Memories are made through CreateMemory, as the owner (or Claude, in its own mind).
 */
final class MemoriesContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Named $named,
        private readonly Kept $kept,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('the owner has a :kind called :title')]
    public function theOwnerHas(string $kind, string $title): void
    {
        $this->named->name($title, $this->done(fn (): mixed => $this->pipelines->run(
            CreateMemory::class,
            new NewMemory(new By(Maker::Owner), 'owner', $kind, $title, 'the owner said so'),
        )));
    }

    #[Given('the owner has a :sport activity called :title')]
    public function theOwnerHasAnActivity(string $sport, string $title): void
    {
        $this->named->name($title, $this->done(fn (): mixed => $this->pipelines->run(CreateMemory::class, new NewMemory(
            new By(Maker::Owner),
            'owner',
            'activity',
            $title,
            'the owner said so',
            properties: ['sport' => $sport],
        ))));
    }

    #[Given('the owner has a :kind called :title that happened in :place')]
    public function theOwnerHasInAPlace(string $kind, string $title, string $place): void
    {
        $this->named->name($title, $this->done(fn (): mixed => $this->pipelines->run(CreateMemory::class, new NewMemory(
            new By(Maker::Owner),
            'owner',
            $kind,
            $title,
            'the owner said so',
            happenedIn: $this->named->ref($place),
        ))));
    }

    #[Given('the owner has a :kind called :title that happened in :place from :from to :to')]
    public function theOwnerHasInAPlaceAtATime(
        string $kind,
        string $title,
        string $place,
        string $from,
        string $to,
    ): void {
        $this->named->name($title, $this->done(fn (): mixed => $this->pipelines->run(CreateMemory::class, new NewMemory(
            new By(Maker::Owner),
            'owner',
            $kind,
            $title,
            'the owner said so',
            happenedFrom: $from,
            happenedTo: $to,
            happenedIn: $this->named->ref($place),
        ))));
    }

    #[Given('Claude has a :kind called :title')]
    public function claudeHas(string $kind, string $title): void
    {
        $this->named->name($title, $this->done(fn (): mixed => $this->pipelines->run(CreateMemory::class, new NewMemory(
            new By(Maker::Claude),
            'claude',
            $kind,
            $title,
            'Claude learned it',
        ))));
    }

    #[Given(':title has been deleted')]
    public function hasBeenDeleted(string $title): void
    {
        $this->done(fn (): mixed => $this->pipelines->run(
            DeleteMemory::class,
            new MemoryToDelete(new By(Maker::Owner), $this->named->ref($title)),
        ));
    }

    #[Given(':from has been merged into :to')]
    public function hasBeenMergedInto(string $from, string $to): void
    {
        $merged = $this->pipelines->run(
            MergeMemories::class,
            new MemoriesToMerge(new By(Maker::Owner), $this->named->ref($to), $this->named->ref($from), false),
        );
        Assert::isInstanceOf($merged, Merged::class, 'Setting up failed: ' . print_r($merged, true));
    }

    #[Given(':title has the note :text')]
    public function hasTheNote(string $title, string $text): void
    {
        $this->named->name($text, $this->done(fn (): mixed => $this->pipelines->run(
            AddNote::class,
            new NoteToAdd(new By(Maker::Owner), $this->named->ref($title), $text),
        )));
    }

    #[Given(':title has the reference :address')]
    public function hasTheReference(string $title, string $address): void
    {
        $this->named->name($address, $this->done(fn (): mixed => $this->pipelines->run(
            AddReference::class,
            new ReferenceToAdd(new By(Maker::Owner), $this->named->ref($title), $address),
        )));
    }

    #[Given(':title is also known as :alias')]
    public function isAlsoKnownAs(string $title, string $alias): void
    {
        $this->named->name($alias, $this->done(fn (): mixed => $this->pipelines->run(
            AddAlias::class,
            new AliasToAdd(new By(Maker::Owner), $this->named->ref($title), $alias),
        )));
    }

    #[Given(':from has been linked :type to :to')]
    public function hasBeenLinked(string $from, string $type, string $to): void
    {
        $this->named->name("{$from} {$type} {$to}", $this->done(fn (): mixed => $this->pipelines->run(
            LinkMemories::class,
            new LinkToMake(new By(Maker::Owner), $this->named->ref($from), $this->named->ref($to), $type),
        )));
    }

    #[Then(':title is called :name')]
    public function isCalled(string $title, string $name): void
    {
        Assert::same($this->kept->memory($title)->title, $name);
    }

    #[Then('there is a :kind called :title in the owner\'s mind, made by the owner')]
    public function thereIsInTheOwnersMind(string $kind, string $title): void
    {
        $this->thereIs($kind, $title, 'owner', Maker::Owner);
    }

    #[Then('there is a :kind called :title in Claude\'s mind, made by Claude')]
    public function thereIsInClaudesMind(string $kind, string $title): void
    {
        $this->thereIs($kind, $title, 'claude', Maker::Claude);
    }

    private function thereIs(string $kind, string $title, string $mind, Maker $maker): void
    {
        Assert::isInstanceOf(
            $this->lastResult->value,
            Recorded::class,
            'Nothing was made: ' . print_r($this->lastResult->value, true),
        );
        $memory = $this->kept->memory($title);
        Assert::same($memory->kind->value, $kind);
        Assert::same($memory->ref->mind->value, $mind);
        Assert::same($memory->madeBy, $maker);
    }

    /**
     * What a use case a `Given` sets up with made, `owner/<id>`; it must succeed.
     *
     * @param Closure(): mixed $useCase runs it (`Pipelines::run()`) and gives what it gave
     */
    private function done(Closure $useCase): string
    {
        $result = $useCase();
        Assert::isInstanceOf($result, Recorded::class, 'Setting up failed: ' . print_r($result, true));

        return $result->ref;
    }
}
