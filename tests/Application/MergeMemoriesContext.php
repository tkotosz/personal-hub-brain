<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ChangeMemory\ChangeMemory;
use App\Application\ChangeMemory\Data\MemoryChanges;
use App\Application\CreateMemory\CreateMemory;
use App\Application\CreateMemory\Data\NewMemory;
use App\Application\MergeMemories\Data\MemoriesToMerge;
use App\Application\MergeMemories\Data\Merged;
use App\Application\MergeMemories\Error\BothLed;
use App\Application\MergeMemories\Error\DifferentKinds;
use App\Application\MergeMemories\Error\DifferentMinds;
use App\Application\MergeMemories\Error\KeepTheLed;
use App\Application\MergeMemories\Error\SameMemory;
use App\Application\MergeMemories\MergeMemories;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\Recorded;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Reference;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Safe\DateTimeImmutable;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of MergeMemories (features/merge_memories.feature). */
final class MergeMemoriesContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly Named $named,
        private readonly MemoryStore $store,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('the owner has a note called :title, kept because :why')]
    public function theOwnerHasANoteKeptBecause(string $title, string $why): void
    {
        $this->named->name($title, $this->done(fn (): mixed => $this->pipelines->run(
            CreateMemory::class,
            new NewMemory(new By(Maker::Owner), 'owner', 'note', $title, 'the owner said so', why: $why),
        )));
    }

    #[Given(':title applies when :when')]
    public function appliesWhen(string $title, string $when): void
    {
        $this->done(fn (): mixed => $this->pipelines->run(
            ChangeMemory::class,
            new MemoryChanges(new By(Maker::Owner), $this->named->ref($title), ['applies_when' => $when]),
        ));
    }

    #[Given('the owner has a :sport activity called :title, starting at :from')]
    public function theOwnerHasAnActivityStartingAt(string $sport, string $title, string $from): void
    {
        $this->named->name($title, $this->done(fn (): mixed => $this->pipelines->run(CreateMemory::class, new NewMemory(
            new By(Maker::Owner),
            'owner',
            'activity',
            $title,
            'the owner said so',
            happenedFrom: $from,
            properties: ['sport' => $sport],
        ))));
    }

    #[Given('the owner merged :merge into :keep')]
    public function theOwnerMerged(string $merge, string $keep): void
    {
        $merged = $this->pipelines->run(
            MergeMemories::class,
            new MemoriesToMerge(new By(Maker::Owner), $this->named->ref($keep), $this->named->ref($merge), false),
        );
        Assert::isInstanceOf($merged, Merged::class, 'Setting up failed: ' . print_r($merged, true));
    }

    #[When('the owner merges :merge into :keep')]
    public function theOwnerMerges(string $merge, string $keep): void
    {
        $this->merge(Maker::Owner, $merge, $keep, false);
    }

    #[When('Claude merges :merge into :keep')]
    public function claudeMerges(string $merge, string $keep): void
    {
        $this->merge(Maker::Claude, $merge, $keep, false);
    }

    #[When('the owner previews merging :merge into :keep')]
    public function theOwnerPreviewsMerging(string $merge, string $keep): void
    {
        $this->merge(Maker::Owner, $merge, $keep, true);
    }

    #[Then('it says it moves :notes notes, :references references, :aliases aliases and :links links')]
    public function itSaysItMoves(int $notes, int $references, int $aliases, int $links): void
    {
        $summary = $this->merged()->summary;
        Assert::same(
            [$summary->notes, count($summary->references), $summary->aliases, $summary->links],
            [$notes, $references, $aliases, $links],
        );
    }

    #[Then('it says :count other memories point at it now')]
    public function itSaysOthersPoint(int $count): void
    {
        Assert::same($this->merged()->summary->pointing, $count);
    }

    #[Then('it says it drops:')]
    public function itSaysItDrops(TableNode $dropped): void
    {
        Assert::same(
            array_map(static fn (string $line): array => ['dropped' => $line], $this->merged()->summary->dropped),
            $dropped->getColumnsHash(),
        );
    }

    #[Then('/^it says "([^"]+)" fills: (.+)$/')]
    public function itSaysItFills(string $title, string $fields): void
    {
        Assert::same($this->merged()->summary->keptTitle, $title);
        Assert::same(implode(', ', $this->merged()->summary->filled) ?: 'nothing', $fields);
    }

    #[Then(':title is kept because :why, applying when :when')]
    public function isKeptBecause(string $title, string $why, string $when): void
    {
        $memory = $this->memory($title);
        Assert::same([$memory->why, $memory->appliesWhen], [$why, $when]);
    }

    #[Then(':title happened from :from')]
    public function happenedFrom(string $title, string $from): void
    {
        Assert::eq($this->memory($title)->happenedAt?->from, new DateTimeImmutable($from));
    }

    #[Then('/^"([^"]+)" holds the references (.+)$/')]
    public function holdsTheReferences(string $title, string $addresses): void
    {
        $held = array_map(
            static fn (Reference $reference): string => $reference->address,
            $this->store->referencesOf($this->named->memory($title)),
        );
        $wanted = explode(', ', $addresses);
        sort($held);
        sort($wanted);
        Assert::same($held, $wanted);
    }

    #[Then('it is refused: a memory isn\'t merged into itself')]
    public function itIsRefusedAsTheSame(): void
    {
        Assert::isInstanceOf($this->lastResult->value, SameMemory::class);
    }

    #[Then('it is refused: a :keep and a :merge are two kinds')]
    public function itIsRefusedAsTwoKinds(string $keep, string $merge): void
    {
        $refusal = $this->lastResult->value;
        Assert::isInstanceOf($refusal, DifferentKinds::class);
        Assert::same([$refusal->keep->value, $refusal->merge->value], [$keep, $merge]);
    }

    #[Then('it is refused: the two are in two minds')]
    public function itIsRefusedAsTwoMinds(): void
    {
        Assert::isInstanceOf($this->lastResult->value, DifferentMinds::class);
    }

    #[Then('it is refused: both are led by :service')]
    public function itIsRefusedAsBothLed(string $service): void
    {
        Assert::eq($this->lastResult->value, new BothLed($service));
    }

    #[Then('it is refused: keep :title, which :service leads')]
    public function itIsRefusedToKeepTheLed(string $title, string $service): void
    {
        Assert::eq($this->lastResult->value, new KeepTheLed($this->named->memory($title), $service));
    }

    private function merge(Maker $maker, string $merge, string $keep, bool $preview): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            MergeMemories::class,
            new MemoriesToMerge(new By($maker), $this->named->ref($keep), $this->named->ref($merge), $preview),
        ));
    }

    private function merged(): Merged
    {
        $merged = $this->lastResult->value;
        Assert::isInstanceOf($merged, Merged::class, 'Not merged: ' . print_r($merged, true));

        return $merged;
    }

    private function memory(string $title): Memory
    {
        $memory = $this->store->memory($this->named->memory($title));
        Assert::notNull($memory);

        return $memory;
    }

    private function done(callable $useCase): string
    {
        $result = $useCase();
        Assert::isInstanceOf($result, Recorded::class, 'Setting up failed: ' . print_r($result, true));

        return $result->ref;
    }
}
