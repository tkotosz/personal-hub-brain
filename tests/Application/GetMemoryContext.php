<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\GetMemory\Data\WhichMemory;
use App\Application\GetMemory\GetMemory;
use App\Application\GetMemory\ReadModel\LinkedMemory;
use App\Application\GetMemory\ReadModel\MemoryView;
use App\Domain\Memory\Alias;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Memory;
use App\Domain\Memory\Note;
use App\Domain\Memory\Reference;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of GetMemory (features/get_memory.feature). */
final class GetMemoryContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly Named $named,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner reads :title')]
    public function theOwnerReads(string $title): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            GetMemory::class,
            new WhichMemory(Maker::Owner, $this->named->ref($title)),
        ));
    }

    #[When('the owner reads a memory that doesn\'t exist')]
    public function theOwnerReadsNothing(): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            GetMemory::class,
            new WhichMemory(Maker::Owner, 'owner/00000000-0000-7000-8000-999999999999'),
        ));
    }

    #[Then('they read a :kind called :title, not deleted')]
    public function theyReadAMemory(string $kind, string $title): void
    {
        $this->theyRead($kind, $title, false);
    }

    #[Then('they read a :kind called :title, deleted')]
    public function theyReadADeletedMemory(string $kind, string $title): void
    {
        $this->theyRead($kind, $title, true);
    }

    private function theyRead(string $kind, string $title, bool $deleted): void
    {
        $memory = $this->view()->memory;
        Assert::same($memory->kind->value, $kind);
        Assert::same($memory->title, $title);
        Assert::same($memory->isDeleted(), $deleted);
    }

    #[Then('they read that it happened in the :kind :title, deleted')]
    public function theyReadWhereItHappened(string $kind, string $title): void
    {
        $place = $this->view()->happenedIn;
        Assert::notNull($place, 'It happened nowhere');
        Assert::same($place->kind->value, $kind);
        Assert::same($place->title, $title);
        Assert::true($place->isDeleted());
    }

    #[Then('/^they read that (\\d+) happened there, the latest: (.+)$/')]
    public function theyReadWhatHappenedThere(string $count, string $titles): void
    {
        $view = $this->view();
        Assert::same($view->happenedHereCount, (int) $count);
        Assert::same(
            array_map(static fn (Memory $here): string => '"' . $here->title . '"', $view->happenedHere),
            explode(', ', $titles),
        );
    }

    #[Then('they read the notes :texts')]
    public function theyReadTheNotes(string $texts): void
    {
        Assert::same(array_map(static fn (Note $note): string => $note->text, $this->view()->notes), [$texts]);
    }

    #[Then('they read the references :addresses')]
    public function theyReadTheReferences(string $addresses): void
    {
        Assert::same(
            array_map(static fn (Reference $r): string => $r->address, $this->view()->references),
            [$addresses],
        );
    }

    #[Then('they read the aliases :aliases')]
    public function theyReadTheAliases(string $aliases): void
    {
        Assert::same(array_map(static fn (Alias $a): string => $a->name, $this->view()->aliases), [$aliases]);
    }

    #[Then('they read the links:')]
    public function theyReadTheLinks(TableNode $links): void
    {
        Assert::same(
            array_map(static fn (LinkedMemory $link): array => [
                'way' => $link->outgoing ? 'to' : 'from',
                'type' => $link->link->type->value,
                'other' => $link->otherTitle,
            ], $this->view()->links),
            $links->getColumnsHash(),
        );
    }

    private function view(): MemoryView
    {
        Assert::isInstanceOf(
            $this->lastResult->value,
            MemoryView::class,
            'Nothing read: ' . print_r($this->lastResult->value, true),
        );

        return $this->lastResult->value;
    }
}
