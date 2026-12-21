<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ChangeNote\ChangeNote;
use App\Application\ChangeNote\Data\NoteChange;
use App\Application\Shared\Data\By;
use App\Domain\Memory\Maker;
use Behat\Behat\Context\Context;
use Behat\Step\When;
use Turnout\Pipelines;

/** The steps of ChangeNote (features/change_note.feature). */
final class ChangeNoteContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly Named $named
    ) {
    }

    #[When('the owner rewrites the note :old as :new')]
    public function theOwnerRewrites(string $old, string $new): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            ChangeNote::class,
            new NoteChange(new By(Maker::Owner), $this->named->ref($old), $new),
        ));
    }
}
