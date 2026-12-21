<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\ProposeMemory;

use App\Application\ProposeMemory\Component\MakeCandidate;
use App\Application\ProposeMemory\Data\MemoryProposal;
use App\Domain\Intake\Candidate;
use App\Domain\Memory\InvalidValue;
use App\Infrastructure\Memory\InMemoryCandidates;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Tkotosz\CloudEventsOutbox\SystemClock;

/** The edges of what a proposal may say (the business rules are in features/propose_memory.feature). */
final class MakeCandidateTest extends TestCase
{
    /** @return iterable<string, array{MemoryProposal, string}> the proposal, and the field refused */
    public static function refused(): iterable
    {
        yield 'an empty proposal id' => [self::note(proposalId: '  '), 'proposal_id'];
        yield 'a proposal id of 201 characters' => [self::note(proposalId: str_repeat('p', 201)), 'proposal_id'];
        yield 'a service with a capital' => [self::note(service: 'Notes'), 'service'];
        yield 'an empty service' => [self::note(service: ''), 'service'];
        yield 'an empty record id' => [self::note(recordId: ''), 'record_id'];
        yield 'a record id of 201 characters' => [self::note(recordId: str_repeat('r', 201)), 'record_id'];
        yield 'a change that is neither' => [self::note(change: 'changed'), 'change'];
        yield 'a kind that is none' => [self::note(kind: 'thing'), 'kind'];
        yield 'a time that is a word' => [self::note(happenedFrom: 'yesterday'), 'happened_from'];
        yield 'a span that ends before it starts' => [
            self::note(happenedFrom: '2026-12-20T10:00:00Z', happenedTo: '2026-12-20T09:00:00Z'),
            'happened_to',
        ];
        yield 'an end without a start' => [self::note(happenedTo: '2026-12-20T09:00:00Z'), 'happened_from'];
        yield 'a shape that is not GeoJSON' => [self::note(happenedShape: 'a hill'), 'happened_shape'];
        yield 'properties that are a list' => [self::note(properties: [1, 2]), 'properties'];
        yield 'a small copy that is text' => [self::note(smallCopy: 'subject'), 'small_copy'];
        yield 'aliases that are not text' => [self::note(aliases: [1]), 'aliases'];
        yield 'a person born before 1900' => [
            self::note(kind: 'person', properties: ['birth_year' => 1800]),
            'properties',
        ];
    }

    #[DataProvider('refused')]
    public function testARefusalNamesTheField(MemoryProposal $proposal, string $field): void
    {
        $refused = self::make($proposal);

        self::assertInstanceOf(InvalidValue::class, $refused);
        self::assertSame($field, $refused->field);
    }

    public function testADeletionIsNotCheckedForItsKindsProperties(): void
    {
        $made = self::make(new MemoryProposal('p-1', 'activities', 'ride-1', 'deleted', 'activity'));

        self::assertInstanceOf(Candidate::class, $made);
        self::assertSame('(no title)', $made->message->title);
    }

    public function testAPropertyGivenAsNullIsLeftOut(): void
    {
        $made = self::make(self::note(
            service: 'activities',
            kind: 'activity',
            properties: ['sport' => 'cycling', 'distance_m' => 1200, 'elevation_gain_m' => null],
        ));

        self::assertInstanceOf(Candidate::class, $made);
        self::assertEquals(['sport' => 'cycling', 'distance_m' => 1200], $made->message->properties);
    }

    public function testAnEmptyTextIsNoText(): void
    {
        $proposal = self::note();
        $made = self::make(new MemoryProposal(
            $proposal->proposalId,
            $proposal->service,
            $proposal->recordId,
            $proposal->change,
            $proposal->kind,
            'Water meter',
            evidence: '  ',
        ));

        self::assertInstanceOf(Candidate::class, $made);
        self::assertNull($made->message->evidence);
    }

    public function testOneMomentGivesTheSameEnd(): void
    {
        $made = self::make(self::note(happenedFrom: '2026-12-20T10:00:00+01:00'));

        self::assertInstanceOf(Candidate::class, $made);
        self::assertEquals($made->message->happenedFrom, $made->message->happenedTo);
    }

    public function testTheSameContentsHaveTheSameHashWhateverTheKeysOrder(): void
    {
        $one = self::make(self::note(
            properties: ['a' => 1, 'b' => ['c' => 1, 'd' => 2]],
            smallCopy: ['x' => 1, 'y' => 2],
        ));
        $other = self::make(self::note(
            properties: ['b' => ['d' => 2, 'c' => 1], 'a' => 1],
            smallCopy: ['y' => 2, 'x' => 1],
        ));
        $changed = self::make(self::note(properties: ['a' => 2]));

        self::assertInstanceOf(Candidate::class, $one);
        self::assertInstanceOf(Candidate::class, $other);
        self::assertInstanceOf(Candidate::class, $changed);
        self::assertSame($one->payloadHash, $other->payloadHash);
        self::assertNotSame($one->payloadHash, $changed->payloadHash);
    }

    public function testAliasesAreTrimmedAndKeptOnce(): void
    {
        $made = self::make(self::note(aliases: [' the meter ', 'the meter', '']));

        self::assertInstanceOf(Candidate::class, $made);
        self::assertSame(['the meter'], $made->message->aliases);
    }

    private static function make(MemoryProposal $proposal): Candidate|InvalidValue
    {
        return new MakeCandidate(new InMemoryCandidates(), new SystemClock())($proposal);
    }

    private static function note(
        string $proposalId = 'p-1',
        string $service = 'notes',
        string $recordId = '1',
        string $change = 'observed',
        string $kind = 'note',
        ?string $happenedFrom = null,
        ?string $happenedTo = null,
        ?string $happenedShape = null,
        mixed $properties = null,
        mixed $smallCopy = null,
        mixed $aliases = null,
    ): MemoryProposal {
        return new MemoryProposal(
            $proposalId,
            $service,
            $recordId,
            $change,
            $kind,
            'Water meter',
            $happenedFrom,
            $happenedTo,
            $happenedShape,
            $properties,
            $smallCopy,
            $aliases,
        );
    }
}
