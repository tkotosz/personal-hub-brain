<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\DryRunProposal\DryRunProposal;
use App\Application\ProposeMemory\Data\MemoryProposal;
use App\Domain\Intake\Decision;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Mind;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of DryRunProposal (features/dry_run_proposal.feature). */
final class DryRunProposalContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly LastResult $lastResult,
        private readonly MemoryStore $store,
    ) {
    }

    #[When('the activity :record of :service is tried as :proposalId titled :title')]
    public function theActivityIsTried(string $record, string $service, string $proposalId, string $title): void
    {
        $this->try(new MemoryProposal(
            $proposalId,
            $service,
            $record,
            'observed',
            'activity',
            $title,
            properties: ['sport' => 'cycling'],
        ));
    }

    #[When('an activity without a sport of :service is tried as :proposalId')]
    public function anActivityWithoutASportIsTried(string $service, string $proposalId): void
    {
        $this->try(new MemoryProposal($proposalId, $service, 'ride-1', 'observed', 'activity', 'Morning ride'));
    }

    #[When('the mail :record of :service is tried as :proposalId titled :subject from :sender')]
    public function theMailIsTried(
        string $record,
        string $service,
        string $proposalId,
        string $subject,
        string $sender,
    ): void {
        $this->try(new MemoryProposal(
            $proposalId,
            $service,
            $record,
            'observed',
            'mail',
            $subject,
            properties: ['from' => ['address' => $sender]],
            smallCopy: ['subject' => $subject],
        ));
    }

    #[Then('/^the dry run says (\w+): (.+)$/')]
    public function theDryRunSays(string $outcome, string $reasons): void
    {
        $decision = $this->decision();
        Assert::same($decision->outcome->value, $outcome);
        Assert::same(implode('; ', $decision->reasons), $reasons);
    }

    #[Then('the dry run offers the choices :choices')]
    public function theDryRunOffers(string $choices): void
    {
        Assert::same(
            implode(', ', array_map(
                static fn (Decision $choice, int $index): string => "{$index} {$choice->outcome->value}",
                $this->decision()->choices,
                array_keys($this->decision()->choices),
            )),
            $choices,
        );
    }

    #[Then('the dry run acts on the memory holding :address')]
    public function theDryRunActsOnTheMemoryHolding(string $address): void
    {
        $reference = $this->store->referenceAt($address, Mind::cases());
        Assert::notNull($reference);
        Assert::same($this->decision()->target?->asString(), $reference->memory()->asString());
    }

    private function try(MemoryProposal $proposal): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(DryRunProposal::class, $proposal));
    }

    private function decision(): Decision
    {
        Assert::isInstanceOf($this->lastResult->value, Decision::class, print_r($this->lastResult->value, true));

        return $this->lastResult->value;
    }
}
