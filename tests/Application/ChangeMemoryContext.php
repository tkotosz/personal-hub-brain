<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ChangeMemory\ChangeMemory;
use App\Application\ChangeMemory\Data\MemoryChanges;
use App\Application\ChangeMemory\Error\FieldLocked;
use App\Application\Shared\Data\By;
use App\Domain\Memory\Maker;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of ChangeMemory (features/change_memory.feature). */
final class ChangeMemoryContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly Named $named,
        private readonly Kept $kept,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner renames :title to :new')]
    public function theOwnerRenames(string $title, string $new): void
    {
        $this->change(Maker::Owner, $this->named->ref($title), ['title' => $new]);
    }

    #[When('the system renames :title to :new')]
    public function theSystemRenames(string $title, string $new): void
    {
        $this->change(Maker::System, $this->named->ref($title), ['title' => $new]);
    }

    #[When('the owner renames a memory that doesn\'t exist')]
    public function theOwnerRenamesNothing(): void
    {
        $this->change(Maker::Owner, 'owner/00000000-0000-7000-8000-999999999999', ['title' => 'Anything']);
    }

    #[When('the owner sets the :field of :title to :value')]
    public function theOwnerSets(string $field, string $title, string $value): void
    {
        $this->change(Maker::Owner, $this->named->ref($title), [$field => $value]);
    }

    #[When('the owner empties the :field of :title')]
    public function theOwnerEmpties(string $field, string $title): void
    {
        $this->change(Maker::Owner, $this->named->ref($title), [$field => null]);
    }

    #[Then('/^the change is refused: (.+)$/')]
    public function theChangeIsRefused(string $sentence): void
    {
        $refusal = $this->lastResult->value;
        Assert::isInstanceOf($refusal, FieldLocked::class, 'Not refused as locked: ' . print_r($refusal, true));
        Assert::same($refusal->sentence(), $sentence);
    }

    #[Then(':title is called :name')]
    public function isCalled(string $title, string $name): void
    {
        Assert::same($this->kept->memory($title)->title, $name);
    }

    #[Then('the :field of :title is :value')]
    public function theFieldIs(string $field, string $title, string $value): void
    {
        Assert::same($this->kept->memory($title)->toRow()[$field] ?? null, $value);
    }

    #[Then(':title has no :field any more')]
    public function hasNoFieldAnyMore(string $title, string $field): void
    {
        Assert::null($this->kept->memory($title)->toRow()[$field] ?? null);
    }

    /** @param array<string, mixed> $fields */
    private function change(Maker $maker, string $memory, array $fields): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            ChangeMemory::class,
            new MemoryChanges(new By($maker), $memory, $fields),
        ));
    }
}
