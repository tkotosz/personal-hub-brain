<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ProposeMemory\Data\MemoryProposal;
use App\Application\ProposeMemory\Error\ProposalIdTaken;
use App\Application\ProposeMemory\ProposeMemory;
use App\Domain\Intake\Candidate;
use App\Domain\Intake\CandidateState;
use App\Infrastructure\Memory\InMemoryCandidates;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

use function Safe\json_decode;

/** The steps of ProposeMemory (features/propose_memory.feature). */
final class ProposeMemoryContext implements Context
{
    /** @var list<mixed> what each proposal of the scenario gave, in order */
    private array $receipts = [];

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly LastResult $lastResult,
        private readonly InMemoryCandidates $candidates,
    ) {
    }

    #[When(':service proposes the :kind :record as :proposalId titled :title')]
    public function proposes(
        string $service,
        string $kind,
        string $record,
        string $proposalId,
        string $title,
    ): void {
        $this->propose(new MemoryProposal(
            $proposalId,
            $service,
            $record,
            'observed',
            $kind,
            $title,
            properties: self::properties($kind),
        ));
    }

    #[When(':service proposes the :kind :record as :proposalId without a title')]
    public function proposesWithoutATitle(
        string $service,
        string $kind,
        string $record,
        string $proposalId,
    ): void {
        $this->propose(new MemoryProposal(
            $proposalId,
            $service,
            $record,
            'observed',
            $kind,
            properties: self::properties($kind),
        ));
    }

    #[When(':service proposes the :kind :record as :proposalId with a title of :length characters')]
    public function proposesWithALongTitle(
        string $service,
        string $kind,
        string $record,
        string $proposalId,
        int $length,
    ): void {
        $this->propose(new MemoryProposal($proposalId, $service, $record, 'observed', $kind, str_repeat('x', $length)));
    }

    #[When(':service proposes the :kind :record as :proposalId titled :title with the properties :json')]
    public function proposesWithProperties(
        string $service,
        string $kind,
        string $record,
        string $proposalId,
        string $title,
        string $json,
    ): void {
        $this->propose(new MemoryProposal(
            $proposalId,
            $service,
            $record,
            'observed',
            $kind,
            $title,
            properties: json_decode($json, true),
        ));
    }

    #[When(':service proposes deleting the :kind :record as :proposalId')]
    public function proposesDeleting(string $service, string $kind, string $record, string $proposalId): void
    {
        $this->propose(new MemoryProposal($proposalId, $service, $record, 'deleted', $kind));
    }

    #[Then('the receipt of :proposalId is for :address, :change, titled :title')]
    public function theReceiptIs(string $proposalId, string $address, string $change, string $title): void
    {
        $candidate = $this->candidates->byProposalId($proposalId);
        Assert::notNull($candidate, "Nothing was proposed as {$proposalId}");
        Assert::same($candidate->message->address, $address);
        Assert::same($candidate->message->change->value, $change);
        Assert::same($candidate->message->title, $title);
    }

    #[Then('the proposal :proposalId is waiting')]
    public function theProposalIsWaiting(string $proposalId): void
    {
        Assert::same($this->candidates->byProposalId($proposalId)?->state, CandidateState::Waiting);
    }

    #[Then('both proposals gave the same receipt')]
    public function bothGaveTheSameReceipt(): void
    {
        Assert::count($this->receipts, 2);
        Assert::allIsInstanceOf($this->receipts, Candidate::class);
        Assert::true($this->receipts[0]->id->equals($this->receipts[1]->id));
    }

    #[Then('there is :count candidate')]
    #[Then('there are :count candidates')]
    public function thereAreCandidates(int $count): void
    {
        Assert::count($this->candidates->inState(CandidateState::Waiting, null, PHP_INT_MAX), $count);
    }

    #[Then('the brain announces that it received :proposalId')]
    public function theBrainAnnouncesReceived(string $proposalId): void
    {
        $candidate = $this->candidates->byProposalId($proposalId);
        Assert::notNull($candidate);
        $announced = $this->candidates->announced();
        Assert::count($announced, 1);
        Assert::same($announced[0]->type, 'brain.proposal.received');
        Assert::same($announced[0]->subject, $proposalId);
        Assert::same($announced[0]->data, ['proposalId' => $proposalId, 'candidateId' => $candidate->id->asString()]);
    }

    #[Then('the brain announces :count proposal received')]
    public function theBrainAnnouncesProposalsReceived(int $count): void
    {
        Assert::count($this->candidates->announced(), $count);
    }

    #[Then('the brain announces nothing about proposals')]
    public function theBrainAnnouncesNothingAboutProposals(): void
    {
        Assert::same($this->candidates->announced(), []);
    }

    #[Then('it is refused: the proposal id :proposalId was already used with other contents')]
    public function itIsRefusedAsTaken(string $proposalId): void
    {
        $refusal = $this->lastResult->value;
        Assert::isInstanceOf($refusal, ProposalIdTaken::class);
        Assert::same($refusal->proposalId, $proposalId);
    }

    private function propose(MemoryProposal $proposal): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(ProposeMemory::class, $proposal));
        $this->receipts[] = $this->lastResult->value;
    }

    /** @return array<string, mixed>|null an activity's sport, which it needs */
    private static function properties(string $kind): ?array
    {
        return $kind === 'activity' ? ['sport' => 'cycling'] : null;
    }
}
