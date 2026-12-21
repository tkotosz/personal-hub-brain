<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ReviewPile\Data\HeldPage;
use App\Application\ReviewPile\Data\PageOfHeld;
use App\Application\ReviewPile\ReviewPile;
use App\Domain\Intake\Candidate;
use App\Domain\Intake\Decision;
use App\Domain\Intake\HeldPosition;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of ReviewPile (features/review_pile.feature). */
final class ReviewPileContext implements Context
{
    /** the page last listed: the next one goes on after it, whatever the scenario did in between */
    private ?HeldPage $listed = null;

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner lists the review pile')]
    public function theOwnerListsThePile(): void
    {
        $this->list(null, null, null);
    }

    #[When('the owner lists the review pile of :service')]
    public function theOwnerListsThePileOf(string $service): void
    {
        $this->list($service, null, null);
    }

    #[When('the owner lists the first :first held proposals')]
    public function theOwnerListsTheFirst(int $first): void
    {
        $this->list(null, $first, null);
    }

    #[When('the owner lists the next :first held proposals')]
    public function theOwnerListsTheNext(int $first): void
    {
        Assert::notNull($this->listed, 'No page was listed before');
        $last = $this->listed->held[array_key_last($this->listed->held)] ?? null;
        Assert::notNull($last, 'The page before it was empty');
        $this->list(null, $first, HeldPosition::of($last));
    }

    #[Then('the pile lists :proposals')]
    public function thePileLists(string $proposals): void
    {
        Assert::same(
            implode(', ', array_map(static fn (Candidate $held): string => $held->proposalId, $this->page()->held)),
            $proposals,
        );
    }

    #[Then('the pile is empty')]
    public function thePileIsEmpty(): void
    {
        Assert::same($this->page()->held, []);
    }

    #[Then('the pile holds :count in all')]
    public function thePileHolds(int $count): void
    {
        Assert::same($this->page()->total, $count);
    }

    #[Then('there is a further page')]
    public function thereIsAFurtherPage(): void
    {
        Assert::true($this->page()->hasNextPage);
    }

    #[Then('there is no further page')]
    public function thereIsNoFurtherPage(): void
    {
        Assert::false($this->page()->hasNextPage);
    }

    #[Then('the held proposal :proposalId has the choices :choices')]
    public function theHeldProposalHasTheChoices(string $proposalId, string $choices): void
    {
        $found = array_values(array_filter(
            $this->page()->held,
            static fn (Candidate $held): bool => $held->proposalId === $proposalId,
        ));
        Assert::count($found, 1, "{$proposalId} is not on the page");
        $decision = $found[0]->decision;
        Assert::notNull($decision);
        Assert::same(
            implode(', ', array_map(
                static fn (Decision $choice, int $index): string => "{$index} {$choice->outcome->value}",
                $decision->choices,
                array_keys($decision->choices),
            )),
            $choices,
        );
    }

    private function list(?string $service, ?int $first, ?HeldPosition $after): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            ReviewPile::class,
            new PageOfHeld($service, $first, $after),
        ));
        $this->listed = $this->lastResult->value instanceof HeldPage ? $this->lastResult->value : null;
    }

    private function page(): HeldPage
    {
        Assert::isInstanceOf($this->lastResult->value, HeldPage::class, print_r($this->lastResult->value, true));

        return $this->lastResult->value;
    }
}
