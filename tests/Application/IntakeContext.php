<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\Intake\IntakeRun;
use App\Application\ProposeMemory\Data\MemoryProposal;
use App\Application\ProposeMemory\ProposeMemory;
use App\Application\Shared\Data\By;
use App\Application\Shared\Recorder;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\ChangeLog\RecordedAction;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\Table;
use App\Domain\Intake\Candidate;
use App\Domain\Intake\CandidateMessage;
use App\Domain\Intake\CandidateState;
use App\Domain\Intake\Change;
use App\Domain\Intake\Decision;
use App\Domain\Intake\FilterRule;
use App\Domain\Intake\SenderPattern;
use App\Domain\Memory\Id;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Mind;
use App\Domain\Memory\Reference;
use App\Infrastructure\Memory\InMemoryCandidates;
use App\Infrastructure\Memory\InMemoryMemoryStore;
use App\Tests\Support\SettableClock;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

use function Safe\json_decode;

/**
 * What the intake's features share: the time, proposals that have arrived, the owner's filter
 * rules, and what a scenario checks about the intake's run, its candidates and the memories it
 * made. Proposals are made through ProposeMemory; the intake itself runs from the use cases'
 * own contexts (ProcessCandidatesContext, ProcessProposalContext).
 */
final class IntakeContext implements Context
{
    private int $rules = 0;

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly LastResult $lastResult,
        private readonly InMemoryCandidates $candidates,
        private readonly Recorder $recorder,
        private readonly MemoryStore $store,
        private readonly InMemoryMemoryStore $memories,
        private readonly SettableClock $clock,
        private readonly Named $named,
    ) {
    }

    #[Given('the time is :moment')]
    public function theTimeIs(string $moment): void
    {
        $this->clock->at($moment);
    }

    #[Given(':service has proposed the :kind :record as :proposalId titled :title')]
    public function hasProposed(string $service, string $kind, string $record, string $proposalId, string $title): void
    {
        $this->propose(new MemoryProposal(
            $proposalId,
            $service,
            $record,
            'observed',
            $kind,
            $title,
            properties: $kind === 'activity' ? ['sport' => 'cycling'] : null,
            smallCopy: $kind === 'activity' ? ['sport' => 'cycling'] : null,
        ));
    }

    #[Given(':service has proposed the activity :record as :proposalId titled :title with the alias :alias')]
    public function hasProposedWithAnAlias(
        string $service,
        string $record,
        string $proposalId,
        string $title,
        string $alias,
    ): void {
        $this->propose(new MemoryProposal(
            $proposalId,
            $service,
            $record,
            'observed',
            'activity',
            $title,
            properties: ['sport' => 'cycling'],
            aliases: [$alias],
        ));
    }

    #[Given(
        ':service has proposed the activity :record as :proposalId titled :title with the aliases :first and :second',
    )]
    public function hasProposedWithTwoAliases(
        string $service,
        string $record,
        string $proposalId,
        string $title,
        string $first,
        string $second,
    ): void {
        $this->propose(new MemoryProposal(
            $proposalId,
            $service,
            $record,
            'observed',
            'activity',
            $title,
            properties: ['sport' => 'cycling'],
            aliases: [$first, $second],
        ));
    }

    #[Given(':service has proposed the activity :record as :proposalId without a title')]
    public function hasProposedWithoutATitle(string $service, string $record, string $proposalId): void
    {
        $this->propose(new MemoryProposal(
            $proposalId,
            $service,
            $record,
            'observed',
            'activity',
            null,
            properties: ['sport' => 'cycling'],
            smallCopy: ['sport' => 'cycling'],
        ));
    }

    /** A candidate as an older version of the service may have stored it: aliases not checked for case. */
    #[Given(':service has the proposal :proposalId of the activity :record stored with the aliases :first and :second')]
    public function hasAStoredProposalWithAliases(
        string $service,
        string $proposalId,
        string $record,
        string $first,
        string $second,
    ): void {
        $this->candidates->add(Candidate::arrived(
            $this->candidates->nextId(),
            Mind::Owner,
            $proposalId,
            $service,
            $record,
            new CandidateMessage(
                Change::Observed,
                Kind::Activity,
                'Morning ride',
                null,
                null,
                null,
                ['sport' => 'cycling'],
                CandidateMessage::addressOf($service, $record),
                [],
                [$first, $second],
                null,
            ),
            'a-hash',
            $this->clock->now(),
        ));
    }

    #[Given(':service has proposed the activity :record as :proposalId titled :title, :meters meters long')]
    public function hasProposedWithADistance(
        string $service,
        string $record,
        string $proposalId,
        string $title,
        int $meters,
    ): void {
        $this->propose(new MemoryProposal(
            $proposalId,
            $service,
            $record,
            'observed',
            'activity',
            $title,
            properties: ['sport' => 'cycling', 'distance_m' => $meters],
        ));
    }

    #[Given(':service has proposed the mail :record as :proposalId titled :subject from :sender')]
    public function hasProposedMail(
        string $service,
        string $record,
        string $proposalId,
        string $subject,
        string $sender,
    ): void {
        $this->propose($this->mail($service, $record, $proposalId, $subject, $sender, null));
    }

    #[Given(':service has proposed the mail :record as :proposalId titled :subject from :sender with the text :text')]
    public function hasProposedMailWithText(
        string $service,
        string $record,
        string $proposalId,
        string $subject,
        string $sender,
        string $text,
    ): void {
        $this->propose($this->mail($service, $record, $proposalId, $subject, $sender, $text));
    }

    #[Given(':service has proposed deleting the :kind :record as :proposalId')]
    public function hasProposedDeleting(string $service, string $kind, string $record, string $proposalId): void
    {
        $this->propose(new MemoryProposal($proposalId, $service, $record, 'deleted', $kind));
    }

    #[Given(':service has the proposal :proposalId of an activity that cannot be kept')]
    public function hasAProposalThatCannotBeKept(string $service, string $proposalId): void
    {
        $message = new CandidateMessage(
            Change::Observed,
            Kind::Activity,
            'Broken ride',
            null,
            null,
            null,
            [],
            CandidateMessage::addressOf($service, 'broken'),
            [],
            [],
            null,
        );
        $this->candidates->add(Candidate::arrived(
            $this->candidates->nextId(),
            Mind::Owner,
            $proposalId,
            $service,
            'broken',
            $message,
            'a-hash',
            $this->clock->now(),
        ));
    }

    #[Given('the memory holding :address is called :title in this scenario')]
    public function theMemoryHoldingIsNamed(string $address, string $title): void
    {
        $this->named->name($title, $this->holding($address)->ref->asString());
    }

    #[Given('the owner has the rule :reason to keep mail from :sender')]
    public function theOwnerHasARuleToKeepMail(string $reason, string $sender): void
    {
        $this->rule('mail', Kind::Mail, $sender, null, true, $reason);
    }

    #[Given('the owner has the rule :reason to forget mail from :sender')]
    public function theOwnerHasARuleToForgetMail(string $reason, string $sender): void
    {
        $this->rule('mail', Kind::Mail, $sender, null, false, $reason);
    }

    #[Given('the owner has the rule :reason to keep mail from :sender with :subject in the subject')]
    public function theOwnerHasARuleToKeepMailWithASubject(
        string $reason,
        string $sender,
        string $subject,
    ): void {
        $this->rule('mail', Kind::Mail, $sender, $subject, true, $reason);
    }

    #[Given('the owner has the rule :reason to forget mail from :sender with :subject in the subject')]
    public function theOwnerHasARuleToForgetMailWithASubject(
        string $reason,
        string $sender,
        string $subject,
    ): void {
        $this->rule('mail', Kind::Mail, $sender, $subject, false, $reason);
    }

    #[Given('the owner has the rule :reason to keep mail with :subject in the subject')]
    public function theOwnerHasARuleToKeepAnySenderBySubject(string $reason, string $subject): void
    {
        $this->rule('mail', Kind::Mail, null, $subject, true, $reason);
    }

    #[Given('the owner has the rule :reason to keep topics from :service')]
    public function theOwnerHasARuleToKeepTopics(string $reason, string $service): void
    {
        $this->rule($service, Kind::Topic, null, null, true, $reason);
    }

    #[Then('the intake says :summary')]
    public function theIntakeSays(string $summary): void
    {
        Assert::isInstanceOf($this->lastResult->value, IntakeRun::class, print_r($this->lastResult->value, true));
        Assert::same($this->lastResult->value->summary(), $summary);
    }

    #[Then('/^the proposal "([^"]+)" is decided (\w+): (.+)$/')]
    public function theProposalIsDecided(string $proposalId, string $outcome, string $reasons): void
    {
        $candidate = $this->candidate($proposalId);
        Assert::same($candidate->state, CandidateState::Decided, "{$proposalId} is {$candidate->state->value}");
        $decision = $candidate->decision;
        Assert::notNull($decision);
        Assert::same($decision->outcome->value, $outcome);
        Assert::same(implode('; ', $decision->reasons), $reasons);
    }

    #[Then('/^the proposal "([^"]+)" is held: (.+), with the choices (.+)$/')]
    public function theProposalIsHeld(string $proposalId, string $because, string $choices): void
    {
        $candidate = $this->candidate($proposalId);
        Assert::same($candidate->state, CandidateState::Held, "{$proposalId} is {$candidate->state->value}");
        $decision = $candidate->decision;
        Assert::notNull($decision);
        Assert::same($decision->heldBecause, $because);
        Assert::same(
            implode(', ', array_map(
                static fn (Decision $choice): string => $choice->outcome->value,
                $decision->choices,
            )),
            $choices,
        );
    }

    #[Then('/^the proposal "([^"]+)" failed: (.+)$/')]
    public function theProposalFailed(string $proposalId, string $error): void
    {
        $candidate = $this->candidate($proposalId);
        Assert::same($candidate->state, CandidateState::Failed);
        Assert::same($candidate->error, $error);
    }

    #[Then('the proposal :proposalId is still waiting')]
    public function theProposalIsStillWaiting(string $proposalId): void
    {
        Assert::same($this->candidate($proposalId)->state, CandidateState::Waiting);
    }

    #[Then('the proposal :proposalId keeps no text')]
    public function theProposalKeepsNoText(string $proposalId): void
    {
        Assert::null($this->candidate($proposalId)->message->evidence);
    }

    #[Then('the proposal :proposalId keeps only its reference')]
    public function theProposalKeepsOnlyItsReference(string $proposalId): void
    {
        $message = $this->candidate($proposalId)->message;
        Assert::same($message->title, $message->address);
        Assert::same($message->properties, []);
        Assert::same($message->smallCopy, []);
        Assert::null($message->sender());
        Assert::null($message->evidence);
    }

    #[Then('the proposal :proposalId is still titled :title')]
    public function theProposalIsStillTitled(string $proposalId, string $title): void
    {
        Assert::same($this->candidate($proposalId)->message->title, $title);
        Assert::notNull($this->candidate($proposalId)->message->sender());
    }

    #[Then('there is :count memory')]
    #[Then('there are :count memories')]
    public function thereAreMemories(int $count): void
    {
        Assert::count($this->memories->table(Table::Memories), $count);
    }

    #[Then('the memory holding :address is called :title')]
    public function theMemoryHoldingIsCalled(string $address, string $title): void
    {
        Assert::same($this->holding($address)->title, $title);
    }

    #[Then('/^there is an? (\w+) "([^"]+)" made by the system, proposed by (\S+), holding "([^"]+)"$/')]
    public function thereIsAMemoryProposedBy(string $kind, string $title, string $service, string $address): void
    {
        $memory = $this->holding($address);
        Assert::same($memory->kind->value, $kind);
        Assert::same($memory->title, $title);
        Assert::same($memory->madeBy->value, 'system');
        Assert::same($memory->origin->text, "proposed by {$service}");
        Assert::same($memory->ref->mind->value, 'owner');
    }

    #[Then('the memory holding :address is a mail :title with the text :text')]
    public function theMemoryIsAMailWithText(string $address, string $title, string $text): void
    {
        $memory = $this->holding($address);
        Assert::same($memory->kind, Kind::Mail);
        Assert::same($memory->title, $title);
        Assert::same($memory->origin->evidence, $text);
    }

    #[Then('the memory holding :address has the alias :alias')]
    public function theMemoryHasTheAlias(string $address, string $alias): void
    {
        $names = array_map(
            static fn ($row): string => $row->name,
            $this->store->aliasesOf($this->holding($address)->ref),
        );
        Assert::true(in_array($alias, $names, true), 'Its aliases: ' . implode(', ', $names));
    }

    #[Then('the memory holding :address is :distance meters long')]
    public function theMemoryIsMetersLong(string $address, int $distance): void
    {
        Assert::same($this->holding($address)->properties['distance_m'] ?? null, $distance);
    }

    #[Then('the memory holding :address has :count alias')]
    public function theMemoryHasAliases(string $address, int $count): void
    {
        Assert::count($this->store->aliasesOf($this->holding($address)->ref), $count);
    }

    #[Then('the owner\'s mind has a memory called :title holding :address')]
    public function theOwnersMindHasAMemoryHolding(string $title, string $address): void
    {
        $reference = $this->store->referenceIn(Mind::Owner, $address);
        Assert::notNull($reference, "No memory of the owner holds {$address}");
        Assert::same($this->store->memory($reference->memory())?->title, $title);
    }

    #[Then('no memory holds :address')]
    public function noMemoryHolds(string $address): void
    {
        Assert::null($this->store->referenceAt($address, Mind::cases()));
    }

    #[Then('/^the reference "([^"]+)" keeps the small copy (\{.*\})$/')]
    public function theReferenceHasTheSmallCopy(string $address, string $json): void
    {
        Assert::same($this->reference($address)->smallCopy, json_decode($json, true));
    }

    #[Then('the reference :address is marked gone since :since, its memory kept')]
    public function theReferenceIsMarkedGone(string $address, string $since): void
    {
        $gone = $this->reference($address)->goneAt;
        Assert::notNull($gone);
        Assert::same($gone->format('Y-m-d\TH:i:s\Z'), $since);
        Assert::false($this->holding($address)->isDeleted());
    }

    #[Then('the reference :address is not marked gone')]
    public function theReferenceIsNotMarkedGone(string $address): void
    {
        Assert::null($this->reference($address)->goneAt);
    }

    #[Then('the action was made in the context :context')]
    public function theActionWasMadeInTheContext(string $context): void
    {
        Assert::same($this->latest()->action->context, $context);
    }

    private function propose(MemoryProposal $proposal): void
    {
        $candidate = $this->pipelines->run(ProposeMemory::class, $proposal);
        Assert::isInstanceOf($candidate, Candidate::class, 'Setting up failed: ' . print_r($candidate, true));
    }

    private function mail(
        string $service,
        string $record,
        string $proposalId,
        string $subject,
        string $sender,
        ?string $text,
    ): MemoryProposal {
        return new MemoryProposal(
            $proposalId,
            $service,
            $record,
            'observed',
            'mail',
            $subject,
            properties: ['from' => ['address' => $sender]],
            smallCopy: ['subject' => $subject],
            evidence: $text,
        );
    }

    private function rule(
        string $service,
        Kind $kind,
        ?string $sender,
        ?string $subject,
        bool $keep,
        string $reason,
    ): void {
        $pattern = $sender === null ? null : SenderPattern::from($sender);
        Assert::false($pattern instanceof InvalidValue, "{$sender} is no sender pattern");
        $id = Id::from(sprintf('00000000-0000-7000-9000-%012d', ++$this->rules));
        Assert::isInstanceOf($id, Id::class);
        $now = $this->clock->now();
        $rule = new FilterRule($id, $service, $kind, $pattern, $subject, $keep, $reason, Maker::Owner, $now);
        $recorded = $this->recorder->record(
            new By(Maker::System),
            'set up the filter rule',
            [RowChange::add(Table::FilterRules, $rule->toRow())],
        );
        Assert::false($recorded instanceof ChangedMeanwhile, 'Setting up the rule failed');
    }

    private function candidate(string $proposalId): Candidate
    {
        $candidate = $this->candidates->byProposalId($proposalId);
        Assert::notNull($candidate, "Nothing was proposed as {$proposalId}");

        return $candidate;
    }

    private function reference(string $address): Reference
    {
        $reference = $this->store->referenceAt($address, Mind::cases());
        Assert::notNull($reference, "No memory holds {$address}");

        return $reference;
    }

    private function holding(string $address): Memory
    {
        $memory = $this->store->memory($this->reference($address)->memory());
        Assert::notNull($memory);

        return $memory;
    }

    private function latest(): RecordedAction
    {
        $log = $this->memories->log();
        Assert::notEmpty($log, 'Nothing is recorded');

        return $log[array_key_last($log)];
    }
}
