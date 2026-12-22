<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ChangeNote\ChangeNote;
use App\Application\ChangeNote\Data\NoteChange;
use App\Application\RecentActions\ReadModel\ActionHistory;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\Recorded;
use App\Application\UnmergeMemories\Data\MergeToTakeBack;
use App\Application\UnmergeMemories\Data\Unmerged;
use App\Application\UnmergeMemories\Error\MergeTakenBack;
use App\Application\UnmergeMemories\Error\NotAMerge;
use App\Application\UnmergeMemories\UnmergeMemories;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryStore;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use RuntimeException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of UnmergeMemories (features/unmerge_memories.feature). */
final class UnmergeMemoriesContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly Named $named,
        private readonly MemoryStore $store,
        private readonly ActionHistory $history,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('the owner unmerged the last merge')]
    public function theOwnerUnmerged(): void
    {
        $unmerged = $this->pipelines->run(
            UnmergeMemories::class,
            new MergeToTakeBack(new By(Maker::Owner), $this->lastMerge()),
        );
        Assert::isInstanceOf($unmerged, Unmerged::class, 'Setting up failed: ' . print_r($unmerged, true));
    }

    #[Given('the owner rewrote the note :old as :new')]
    public function theOwnerRewrote(string $old, string $new): void
    {
        $change = new NoteChange(new By(Maker::Owner), $this->named->ref($old), $new);
        $result = $this->pipelines->run(ChangeNote::class, $change);
        Assert::isInstanceOf($result, Recorded::class, 'Setting up failed: ' . print_r($result, true));
    }

    #[When('the owner unmerges the last merge')]
    public function theOwnerUnmergesTheLastMerge(): void
    {
        $this->unmerge($this->lastMerge());
    }

    #[When('the owner unmerges the last action')]
    public function theOwnerUnmergesTheLastAction(): void
    {
        $latest = $this->history->page(Maker::Owner, 1, null)->actions[0] ?? null;
        Assert::notNull($latest);
        $this->unmerge($latest->action->id->asString());
    }

    #[When('the owner unmerges an action that doesn\'t exist')]
    public function theOwnerUnmergesNothing(): void
    {
        $this->unmerge('00000000-0000-7000-8000-999999999999');
    }

    #[Then(':title applies at no particular time')]
    public function appliesAtNoParticularTime(string $title): void
    {
        Assert::null($this->store->memory($this->named->memory($title))?->appliesWhen);
    }

    #[Then('it is refused: the merge was taken back before')]
    public function itIsRefusedAsTakenBack(): void
    {
        Assert::isInstanceOf($this->lastResult->value, MergeTakenBack::class);
    }

    #[Then('it is refused: that is not a merge')]
    public function itIsRefusedAsNoMerge(): void
    {
        Assert::isInstanceOf($this->lastResult->value, NotAMerge::class);
    }

    private function unmerge(string $merge): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            UnmergeMemories::class,
            new MergeToTakeBack(new By(Maker::Owner), $merge),
        ));
    }

    /** The id of the latest merge recorded. */
    private function lastMerge(): string
    {
        foreach ($this->history->page(Maker::Owner, 100, null)->actions as $recorded) {
            if (str_starts_with($recorded->action->reason, 'merge ')) {
                return $recorded->action->id->asString();
            }
        }
        throw new RuntimeException('No merge');
    }
}
