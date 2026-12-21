<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\RemoveNote\Data\NoteToRemove;
use App\Application\RemoveNote\RemoveNote;
use App\Application\Shared\Data\By;
use App\Domain\Memory\Maker;
use Behat\Behat\Context\Context;
use Behat\Step\When;
use Turnout\Pipelines;

/** The steps of RemoveNote (features/remove_note.feature). */
final class RemoveNoteContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly Named $named
    ) {
    }

    #[When('the owner removes the note :text')]
    public function theOwnerRemovesTheNote(string $text): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            RemoveNote::class,
            new NoteToRemove(new By(Maker::Owner), $this->named->ref($text)),
        ));
    }

    #[When('the owner removes a note that doesn\'t exist')]
    public function theOwnerRemovesNothing(): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            RemoveNote::class,
            new NoteToRemove(new By(Maker::Owner), 'owner/00000000-0000-7000-8000-999999999999'),
        ));
    }
}
