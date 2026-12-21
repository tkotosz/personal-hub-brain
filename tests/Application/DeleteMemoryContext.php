<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\DeleteMemory\Data\MemoryToDelete;
use App\Application\DeleteMemory\DeleteMemory;
use App\Application\DeleteMemory\Error\AlreadyDeleted;
use App\Application\Shared\Data\By;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryStore;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of DeleteMemory (features/delete_memory.feature). */
final class DeleteMemoryContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly Named $named,
        private readonly Kept $kept,
        private readonly LastResult $lastResult,
        private readonly MemoryStore $store,
    ) {
    }

    #[When('the owner deletes :title')]
    public function theOwnerDeletes(string $title): void
    {
        $this->delete($this->named->ref($title));
    }

    #[When('the owner deletes a memory that doesn\'t exist')]
    public function theOwnerDeletesNothing(): void
    {
        $this->delete('owner/00000000-0000-7000-8000-999999999999');
    }

    #[Then(':title is deleted')]
    public function isDeleted(string $title): void
    {
        Assert::true($this->kept->memory($title)->isDeleted());
    }

    #[Then('the note :text is still kept')]
    public function theNoteIsStillKept(string $text): void
    {
        $ref = $this->named->memory($text);
        $note = $this->store->note($ref->mind, $ref->id);
        Assert::notNull($note, "The note \"{$text}\" is gone");
    }

    #[Then('it is refused: :title was deleted before')]
    public function itIsRefusedAsDeletedBefore(string $title): void
    {
        Assert::eq($this->lastResult->value, new AlreadyDeleted($this->named->memory($title)));
    }

    private function delete(string $memory): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            DeleteMemory::class,
            new MemoryToDelete(new By(Maker::Owner), $memory),
        ));
    }
}
