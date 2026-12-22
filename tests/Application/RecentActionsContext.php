<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CreateMemory\CreateMemory;
use App\Application\CreateMemory\Data\NewMemory;
use App\Application\RecentActions\Data\PageOfActions;
use App\Application\RecentActions\ReadModel\ActionHistory;
use App\Application\RecentActions\ReadModel\ActionPage;
use App\Application\RecentActions\ReadModel\ActionSummary;
use App\Application\RecentActions\RecentActions;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\Recorded;
use App\Domain\Memory\Maker;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use RuntimeException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of RecentActions (features/recent_actions.feature). */
final class RecentActionsContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly ActionHistory $history,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given(':count actions have been recorded')]
    public function actionsHaveBeenRecorded(int $count): void
    {
        foreach (range(1, $count) as $number) {
            $made = $this->pipelines->run(
                CreateMemory::class,
                new NewMemory(new By(Maker::Owner), 'owner', 'note', "Note {$number}", 'the owner said so'),
            );
            Assert::isInstanceOf($made, Recorded::class, 'Setting up failed: ' . print_r($made, true));
        }
    }

    #[When('the owner lists the actions')]
    public function theOwnerListsTheActions(): void
    {
        $this->list(null, null);
    }

    #[When('the owner lists the first :first actions')]
    public function theOwnerLists(int $first): void
    {
        $this->list($first, null);
    }

    #[When('/^the owner lists the first (\\d+) actions after the action: (.+)$/')]
    public function theOwnerListsAfter(string $first, string $reason): void
    {
        $this->list((int) $first, $this->action($reason));
    }

    #[When('the owner lists the actions after :after')]
    public function theOwnerListsAfterSomething(string $after): void
    {
        $this->list(null, $after);
    }

    #[Then('the actions listed are, newest first:')]
    public function theActionsListedAre(TableNode $actions): void
    {
        Assert::same(
            array_map(
                static fn (ActionSummary $summary): array => ['action' => $summary->action->reason],
                $this->page()->actions,
            ),
            $actions->getColumnsHash(),
        );
    }

    #[Then(':count actions are listed')]
    public function actionsAreListed(int $count): void
    {
        Assert::count($this->page()->actions, $count);
    }

    #[Then('there are more actions after them')]
    public function thereAreMore(): void
    {
        Assert::true($this->page()->hasNextPage);
    }

    #[Then('there are no more actions after them')]
    public function thereAreNoMore(): void
    {
        Assert::false($this->page()->hasNextPage);
    }

    #[Then(':count actions are recorded in all')]
    public function actionsAreRecordedInAll(int $count): void
    {
        Assert::same($this->page()->total, $count);
    }

    private function list(?int $first, ?string $after): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            RecentActions::class,
            new PageOfActions(Maker::Owner, $first, $after),
        ));
    }

    private function page(): ActionPage
    {
        Assert::isInstanceOf($this->lastResult->value, ActionPage::class, print_r($this->lastResult->value, true));

        return $this->lastResult->value;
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
