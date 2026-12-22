<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ChangeMemory\ChangeMemory;
use App\Application\ChangeMemory\Data\MemoryChanges;
use App\Application\RecentActions\ReadModel\ActionHistory;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\Recorded;
use App\Application\UndoAction\Data\ActionToUndo;
use App\Application\UndoAction\Data\Undone;
use App\Application\UndoAction\Error\AlreadyUndone;
use App\Application\UndoAction\Error\UndoBlocked;
use App\Application\UndoAction\UndoAction;
use App\Domain\ChangeLog\Action;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryStore;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use RuntimeException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of UndoAction (features/undo_action.feature). */
final class UndoActionContext implements Context
{
    public function __construct(
        private readonly Run $run,
        private readonly Pipelines $pipelines,
        private readonly Named $named,
        private readonly ActionHistory $history,
        private readonly MemoryStore $store,
        private readonly LastResult $lastResult,
    ) {
    }

    /** The same change as the `When` "the owner renames", set up beforehand (one step text has one definition). */
    #[Given('the owner renamed :title to :new')]
    public function theOwnerRenamed(string $title, string $new): void
    {
        $result = $this->pipelines->run(
            ChangeMemory::class,
            new MemoryChanges(new By(Maker::Owner), $this->named->ref($title), ['title' => $new]),
        );
        Assert::isInstanceOf($result, Recorded::class, 'Setting up failed: ' . print_r($result, true));
    }

    #[Given('the owner undid the last action')]
    public function theOwnerUndidTheLastAction(): void
    {
        $this->undid($this->latest()->id->asString());
    }

    #[Given('/^the owner undid the action: (.+)$/')]
    public function theOwnerUndidTheAction(string $reason): void
    {
        $this->undid($this->action($reason));
    }

    #[When('the owner undoes the last action')]
    public function theOwnerUndoesTheLastAction(): void
    {
        $this->undo($this->latest()->id->asString());
    }

    #[When('/^the owner undoes the action: (.+)$/')]
    public function theOwnerUndoesTheAction(string $reason): void
    {
        $this->undo($this->action($reason));
    }

    #[When('the owner undoes an action that doesn\'t exist')]
    public function theOwnerUndoesNothing(): void
    {
        $this->undo('00000000-0000-7000-8000-999999999999');
    }

    #[Then('it is refused: that action was undone before')]
    public function itIsRefusedAsUndone(): void
    {
        Assert::isInstanceOf($this->lastResult->value, AlreadyUndone::class);
    }

    #[Then('it is refused, blocked by:')]
    public function itIsRefusedAsBlocked(TableNode $actions): void
    {
        $refusal = $this->lastResult->value;
        Assert::isInstanceOf($refusal, UndoBlocked::class, 'Not blocked: ' . print_r($refusal, true));
        Assert::same(
            array_map(static fn (Action $action): array => ['action' => $action->reason], $refusal->by),
            $actions->getColumnsHash(),
        );
    }

    #[Then('there is no memory :title')]
    public function thereIsNoMemory(string $title): void
    {
        Assert::null($this->store->memory($this->named->memory($title)));
    }

    private function undo(string $action): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            UndoAction::class,
            new ActionToUndo(new By(Maker::Owner), $action),
        ));
    }

    private function undid(string $action): void
    {
        $result = $this->pipelines->run(UndoAction::class, new ActionToUndo(new By(Maker::Owner), $action));
        Assert::isInstanceOf($result, Undone::class, 'Not undone: ' . print_r($result, true));
    }

    /** The newest action of the change log. */
    private function latest(): Action
    {
        $latest = $this->history->page(Maker::Owner, 1, null)->actions[0] ?? null;
        Assert::notNull($latest, 'Nothing is recorded');

        return $latest->action;
    }

    /** The id of the latest action recorded for this reason. */
    private function action(string $reason): string
    {
        foreach ($this->history->page(Maker::Owner, 100, null)->actions as $summary) {
            if ($summary->action->reason === $reason) {
                return $summary->action->id->asString();
            }
        }
        throw new RuntimeException("No action: {$reason}");
    }
}
