<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AddAlias\AddAlias;
use App\Application\AddAlias\Data\AliasToAdd;
use App\Application\AddNote\AddNote;
use App\Application\AddNote\Data\NoteToAdd;
use App\Application\CreateMemory\CreateMemory;
use App\Application\CreateMemory\Data\NewMemory;
use App\Application\DeleteMemory\Data\MemoryToDelete;
use App\Application\DeleteMemory\DeleteMemory;
use App\Application\LinkMemories\Data\LinkToMake;
use App\Application\LinkMemories\LinkMemories;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Recorder;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\Id;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Moment;
use App\Tests\Support\TestRows;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Closure;
use Psr\Clock\ClockInterface;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/**
 * Memories a scenario starts with, named by their titles, and what any scenario checks about a
 * memory. Memories are made through CreateMemory, as the owner (or Claude, in its own mind).
 *
 * The references and merges a scenario starts with are recorded as rows here, as the owner,
 * until the use case that makes each is ported (AddReference, MergeMemories): the task porting one
 * switches its `Given` to run it.
 */
final class MemoriesContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Named $named,
        private readonly Kept $kept,
        private readonly LastResult $lastResult,
        private readonly MemoryStore $store,
        private readonly Recorder $recorder,
        private readonly ClockInterface $clock,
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

    /** Recorded as rows, as a merge leaves them (its `merged_into` link, the memory deleted), until W7 ports merging. */
    #[Given(':from has been merged into :to')]
    public function hasBeenMergedInto(string $from, string $to): void
    {
        $memory = $this->kept->memory($from);
        $before = $memory->toRow();
        $now = Moment::write($this->clock->now());
        $into = $this->named->memory($to);
        $this->setUp([
            RowChange::add(Table::Links, TestRows::link($this->store->nextId(), $memory->ref, $into, [
                'type' => 'merged_into',
                'made_by' => 'owner',
                'made_at' => $now,
            ])),
            RowChange::update(Table::Memories, $before, [...$before, 'deleted_at' => $now]),
        ]);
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
        $memory = $this->named->memory($title);
        $id = $this->store->nextId();
        $this->setUp([RowChange::add(Table::References, TestRows::reference($id, $memory, [
            'address' => $address,
            'small_copy' => [],
            'added_at' => Moment::write($this->clock->now()),
        ]))]);
        $this->named->name($address, self::ref($memory, $id));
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

    /**
     * Rows a scenario starts with, recorded as one action of the owner's.
     *
     * @param non-empty-list<RowChange> $changes
     */
    private function setUp(array $changes): void
    {
        Assert::isInstanceOf($this->recorder->record(new By(Maker::Owner), 'set up', $changes), Id::class);
    }

    private static function ref(MemoryRef $memory, Id $id): string
    {
        return new MemoryRef($memory->mind, $id)->asString();
    }
}
