<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\RestoreMemory\Data\MemoryToRestore;
use App\Application\RestoreMemory\Error\MergedAway;
use App\Application\RestoreMemory\Error\NotDeleted;
use App\Application\RestoreMemory\RestoreMemory;
use App\Application\Shared\Data\By;
use App\Domain\Memory\Maker;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of RestoreMemory (features/restore_memory.feature). */
final class RestoreMemoryContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly Named $named,
        private readonly Kept $kept,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner restores :title')]
    public function theOwnerRestores(string $title): void
    {
        $this->restore($this->named->ref($title));
    }

    #[When('the owner restores a memory that doesn\'t exist')]
    public function theOwnerRestoresNothing(): void
    {
        $this->restore('owner/00000000-0000-7000-8000-999999999999');
    }

    #[Then(':title is not deleted')]
    public function isNotDeleted(string $title): void
    {
        Assert::false($this->kept->memory($title)->isDeleted());
    }

    #[Then('it is refused: :title is not deleted')]
    public function itIsRefusedAsNotDeleted(string $title): void
    {
        Assert::eq($this->lastResult->value, new NotDeleted($this->named->memory($title)));
    }

    #[Then('it is refused: :title was merged into :into')]
    public function itIsRefusedAsMergedAway(string $title, string $into): void
    {
        Assert::eq(
            $this->lastResult->value,
            new MergedAway($this->named->memory($title), $this->named->memory($into)),
        );
    }

    private function restore(string $memory): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            RestoreMemory::class,
            new MemoryToRestore(new By(Maker::Owner), $memory),
        ));
    }
}
