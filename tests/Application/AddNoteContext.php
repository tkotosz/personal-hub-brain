<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AddNote\AddNote;
use App\Application\AddNote\Data\NoteToAdd;
use App\Application\GetMemory\ReadModel\MemoryViews;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\Recorded;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Mind;
use App\Domain\Memory\Note;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of AddNote (features/add_note.feature), and what any scenario checks about a memory's notes. */
final class AddNoteContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly Named $named,
        private readonly MemoryViews $views,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner adds the note :text to :title')]
    public function theOwnerAddsTheNote(string $text, string $title): void
    {
        $this->add(Maker::Owner, $text, $title);
    }

    #[When('Claude adds the note :text to :title')]
    public function claudeAddsTheNote(string $text, string $title): void
    {
        $this->add(Maker::Claude, $text, $title);
    }

    #[Then('the notes of :title are, oldest first:')]
    public function theNotesAre(string $title, TableNode $notes): void
    {
        $view = $this->views->view($this->named->memory($title), Mind::cases());
        Assert::notNull($view);
        Assert::same(
            array_map(
                static fn (Note $note): array => ['text' => $note->text, 'by' => $note->madeBy->value],
                $view->notes,
            ),
            $notes->getColumnsHash(),
        );
    }

    #[Then(':title has no notes')]
    public function hasNoNotes(string $title): void
    {
        Assert::same($this->views->view($this->named->memory($title), Mind::cases())?->notes, []);
    }

    private function add(Maker $maker, string $text, string $title): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            AddNote::class,
            new NoteToAdd(new By($maker), $this->named->ref($title), $text),
        ));
        if ($this->lastResult->value instanceof Recorded) {
            $this->named->name($text, $this->lastResult->value->ref);
        }
    }
}
