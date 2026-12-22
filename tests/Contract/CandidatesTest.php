<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Intake\Candidate;
use App\Domain\Intake\CandidateMessage;
use App\Domain\Intake\Candidates;
use App\Domain\Intake\CandidateState;
use App\Domain\Intake\Change;
use App\Domain\Intake\Decision;
use App\Domain\Intake\HeldPosition;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Kind;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\Mind;
use App\Domain\Memory\Shape;
use App\Infrastructure\Memory\InMemoryCandidates;
use App\Tests\Support\TestDatabase;
use Closure;
use LogicException;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/**
 * Both candidate stores behave the same: the in-memory one the application tests use, and
 * PostgreSQL (migrations/006-intake.sql; the event in the outbox table, in the same transaction).
 *
 * @phpstan-type Announced array{type: string, subject: string, data: array<mixed>}
 * @phpstan-type Made array{Candidates, Closure(): list<Announced>}
 */
final class CandidatesTest extends TestCase
{
    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): Made}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static function (): array {
            $candidates = new InMemoryCandidates();

            return [$candidates, static fn (): array => array_map(
                static fn ($a): array => ['type' => $a->type, 'subject' => $a->subject, 'data' => $a->data],
                $candidates->announced(),
            )];
        }];
        yield 'PostgreSQL' => [static function (): array {
            $pdo = self::$pdo = TestDatabase::migrated();

            return [TestDatabase::candidates($pdo), static fn (): array => TestDatabase::outbox($pdo)];
        }];
    }

    protected function tearDown(): void
    {
        if (self::$pdo !== null) {
            TestDatabase::drop(self::$pdo);
            self::$pdo = null;
        }
    }

    /** @param Closure(): Made $make */
    #[DataProvider('stores')]
    public function testACandidateIsAddedAnnouncedAndReadBackAsItWas(Closure $make): void
    {
        [$candidates, $announced] = $make();
        $candidate = self::candidate($candidates, 'p-1', 'activities', 'ride-1', '2026-12-20T08:00:00.123456+00:00');

        self::assertNull($candidates->add($candidate));

        self::assertEquals($candidate, $candidates->byProposalId('p-1'));
        self::assertNull($candidates->byProposalId('p-2'));
        self::assertSame([[
            'type' => 'brain.proposal.received',
            'subject' => 'p-1',
            'data' => ['proposalId' => 'p-1', 'candidateId' => $candidate->id->asString()],
        ]], $announced());
    }

    /** @param Closure(): Made $make */
    #[DataProvider('stores')]
    public function testAProposalIdIsKeptOnce(Closure $make): void
    {
        [$candidates, $announced] = $make();
        $first = self::candidate($candidates, 'p-1', 'activities', 'ride-1', '2026-12-20T08:00:00+00:00');
        $second = self::candidate($candidates, 'p-1', 'activities', 'ride-2', '2026-12-20T09:00:00+00:00');
        $candidates->add($first);

        $existing = $candidates->add($second);

        self::assertEquals($first, $existing);
        self::assertEquals($first, $candidates->byProposalId('p-1'));
        self::assertCount(1, $candidates->inState(CandidateState::Waiting, null, 10));
        self::assertCount(1, $announced());
    }

    /** @param Closure(): Made $make */
    #[DataProvider('stores')]
    public function testASavedDecisionIsReadBack(Closure $make): void
    {
        [$candidates] = $make();
        $candidate = self::candidate($candidates, 'p-1', 'activities', 'ride-1', '2026-12-20T08:00:00+00:00');
        $candidates->add($candidate);
        $memory = new MemoryRef(Mind::Owner, $candidates->nextId());
        $now = new DateTimeImmutable('2026-12-20T08:05:00+00:00');

        $decided = $candidate->decided(
            Decision::update($memory, ['already holds hub://activities/ride-1']),
            $now,
            $candidates->nextId(),
            $memory->id,
        );
        $candidates->save($decided);

        $read = $candidates->byProposalId('p-1');
        self::assertEquals($decided, $read);
        self::assertSame(CandidateState::Decided, $read?->state);
        self::assertSame($memory->id->asString(), $read->memoryId?->asString());
        self::assertNull($read->message->evidence);

        $failed = $candidate->failed(Decision::keep(['new']), $now, 'The memory could not be made');
        $candidates->save($failed);
        self::assertEquals($failed, $candidates->byProposalId('p-1'));
    }

    /** @param Closure(): Made $make */
    #[DataProvider('stores')]
    public function testCandidatesInAStateComeOldestFirstAtMostAsManyAsAsked(Closure $make): void
    {
        [$candidates] = $make();
        foreach (
            [['p-3', 'notes', '2026-12-20T10:00:00+00:00'], ['p-1', 'activities', '2026-12-20T08:00:00+00:00'],
            ['p-2', 'notes', '2026-12-20T09:00:00+00:00']] as [$proposal, $service, $arrived]
        ) {
            $candidates->add(self::candidate($candidates, $proposal, $service, "record-{$proposal}", $arrived));
        }
        $decided = $candidates->byProposalId('p-3');
        self::assertNotNull($decided);
        $candidates->save($decided->decided(Decision::forget(['no']), new DateTimeImmutable('2026-12-21'), null, null));

        $waiting = static fn (?string $service, int $most): array => array_map(
            static fn (Candidate $c): string => $c->proposalId,
            $candidates->inState(CandidateState::Waiting, $service, $most),
        );

        self::assertSame(['p-1', 'p-2'], $waiting(null, 10));
        self::assertSame(['p-1'], $waiting(null, 1));
        self::assertSame(['p-2'], $waiting('notes', 10));
        self::assertSame([], $candidates->inState(CandidateState::Held, null, 10));
        self::assertSame(['p-3'], array_map(
            static fn (Candidate $c): string => $c->proposalId,
            $candidates->inState(CandidateState::Decided, null, 10),
        ));
    }

    /** @param Closure(): Made $make */
    #[DataProvider('stores')]
    public function testTheReviewPileIsTheHeldCandidatesOldestFirstAPageAfterAPosition(Closure $make): void
    {
        [$candidates] = $make();
        $now = new DateTimeImmutable('2026-12-21');
        foreach (
            [['p-1', 'mail', '2026-12-20T08:00:00.000001+00:00'], ['p-2', 'notes', '2026-12-20T09:00:00+00:00'],
            ['p-3', 'mail', '2026-12-20T10:00:00+00:00'], ['p-4', 'mail', '2026-12-20T11:00:00+00:00'],
            ['p-5', 'mail', '2026-12-20T07:00:00+00:00']] as [$proposal, $service, $arrived]
        ) {
            $candidate = self::candidate($candidates, $proposal, $service, "record-{$proposal}", $arrived);
            $candidates->add($candidate);
            if ($proposal !== 'p-5') {
                $candidates->save($candidate->held(Decision::hold('no rule', [Decision::keep(['k'])]), $now));
            }
        }

        self::assertSame(['p-1', 'p-2', 'p-3', 'p-4'], self::names($candidates->held(null, null, 10)));
        self::assertSame(['p-1', 'p-2'], self::names($candidates->held(null, null, 2)));
        self::assertSame(['p-1', 'p-3', 'p-4'], self::names($candidates->held('mail', null, 10)));
        $second = $candidates->byProposalId('p-2');
        self::assertNotNull($second);
        self::assertSame(['p-3', 'p-4'], self::names($candidates->held(null, HeldPosition::of($second), 10)));
        self::assertSame(['p-3'], self::names($candidates->held('mail', HeldPosition::of($second), 1)));
        self::assertSame(4, $candidates->countHeld(null));
        self::assertSame(3, $candidates->countHeld('mail'));
        self::assertSame(0, $candidates->countHeld('activities'));
    }

    /** @param Closure(): Made $make */
    #[DataProvider('stores')]
    public function testTheHeldCandidatesOfARecordComeOldestFirst(Closure $make): void
    {
        [$candidates] = $make();
        $now = new DateTimeImmutable('2026-12-21');
        $arrivals = [
            ['p-1', 'mail', 'm-1', '2026-12-20T08:00:00+00:00'],
            ['p-2', 'mail', 'm-1', '2026-12-20T09:00:00+00:00'],
            ['p-3', 'mail', 'm-2', '2026-12-20T09:30:00+00:00'],
            ['p-4', 'notes', 'm-1', '2026-12-20T10:00:00+00:00'],
        ];
        foreach ($arrivals as [$proposal, $service, $record, $arrived]) {
            $candidate = self::candidate($candidates, $proposal, $service, $record, $arrived);
            $candidates->add($candidate);
            $hold = Decision::hold('no rule', [Decision::keep(['k']), Decision::forget(['f'])]);
            $candidates->save($candidate->held($hold, $now));
        }

        self::assertSame(['p-1', 'p-2'], array_map(
            static fn (Candidate $c): string => $c->proposalId,
            $candidates->heldOf('mail', 'm-1'),
        ));
        self::assertSame([], $candidates->heldOf('mail', 'm-9'));
    }

    /** @param Closure(): Made $make */
    #[DataProvider('stores')]
    public function testACandidateIsClaimedOnlyWhileItIsInTheStateItWasReadIn(Closure $make): void
    {
        [$candidates] = $make();
        $waiting = self::candidate($candidates, 'p-1', 'notes', 'n-1', '2026-12-20T08:00:00+00:00');
        $candidates->add($waiting);
        $held = $waiting->held(Decision::hold('no rule', [Decision::keep(['k'])]), new DateTimeImmutable('2026-12-21'));

        self::assertTrue($candidates->claim($waiting));

        $candidates->save($held);

        self::assertFalse($candidates->claim($waiting), 'it is held now, not waiting');
        self::assertTrue($candidates->claim($held));

        $candidates->save($held->decided(Decision::forget(['no']), new DateTimeImmutable('2026-12-22'), null, null));

        self::assertFalse($candidates->claim($held), 'it was decided meanwhile');
    }

    /** @param Closure(): Made $make */
    #[DataProvider('stores')]
    public function testAClaimedCandidateIsLockedForOtherTransactionsUntilTheEnd(Closure $make): void
    {
        [$candidates] = $make();
        if (self::$pdo === null) {
            self::markTestSkipped('Only a database locks');
        }
        $candidate = self::candidate($candidates, 'p-1', 'notes', 'n-1', '2026-12-20T08:00:00+00:00');
        $candidates->add($candidate);
        $other = TestDatabase::connection();
        self::$pdo->beginTransaction();

        self::assertTrue($candidates->claim($candidate));

        $other->exec("SET lock_timeout = '200ms'");
        try {
            $other->exec("SELECT id FROM candidates WHERE state = 'waiting' FOR UPDATE");
            self::fail('The claimed candidate should be locked');
        } catch (PDOException $e) {
            self::assertStringContainsString('lock', $e->getMessage());
        } finally {
            self::$pdo->rollBack();
        }
    }

    /** @param Closure(): Made $make */
    #[DataProvider('stores')]
    public function testTheNewestLaterCandidateOfARecordThatIsHeldOrDecidedIsGiven(Closure $make): void
    {
        [$candidates] = $make();
        $now = new DateTimeImmutable('2026-12-21');
        $hold = Decision::hold('no rule', [Decision::keep(['k'])]);
        $arrivals = [
            ['p-1', 'mail', 'm-1', '2026-12-20T08:00:00+00:00', 'waiting'],
            ['p-2', 'mail', 'm-1', '2026-12-20T09:00:00+00:00', 'held'],
            ['p-3', 'mail', 'm-1', '2026-12-20T10:00:00+00:00', 'decided'],
            ['p-4', 'mail', 'm-1', '2026-12-20T11:00:00+00:00', 'waiting'],
            ['p-5', 'mail', 'm-2', '2026-12-20T12:00:00+00:00', 'held'],
            ['p-6', 'notes', 'm-1', '2026-12-20T13:00:00+00:00', 'held'],
        ];
        foreach ($arrivals as [$proposal, $service, $record, $arrived, $state]) {
            $candidate = self::candidate($candidates, $proposal, $service, $record, $arrived);
            $candidates->add($candidate);
            if ($state === 'held') {
                $candidates->save($candidate->held($hold, $now));
            } elseif ($state === 'decided') {
                $candidates->save($candidate->decided(Decision::forget(['no']), $now, null, null));
            }
        }
        $newerOf = static fn (string $proposal): ?string => ($found = $candidates->newerOf(
            $candidates->byProposalId($proposal) ?? throw new LogicException($proposal),
        )) === null ? null : $found->proposalId;

        self::assertSame('p-3', $newerOf('p-1'), 'the newest settled one, not the waiting p-4');
        self::assertSame('p-3', $newerOf('p-2'));
        self::assertNull($newerOf('p-3'), 'only p-4 is newer, and it is waiting');
        self::assertNull($newerOf('p-5'), 'another record');
        self::assertNull($newerOf('p-6'), 'another service');
    }

    /** @param Closure(): Made $make */
    #[DataProvider('stores')]
    public function testForgottenMailBeforeAMomentIsGivenUntilItIsReduced(Closure $make): void
    {
        [$candidates] = $make();
        $forget = Decision::forget(['no rule keeps it']);
        $keep = Decision::keep(['kept']);
        // forgotten mail at 08:00 and 09:00, a forgotten note, a kept mail, a held mail, a waiting one
        $decisions = [
            'old-mail' => [Kind::Mail, $forget, '2026-12-20T08:00:00+00:00'],
            'newer-mail' => [Kind::Mail, $forget, '2026-12-20T09:00:00+00:00'],
            'note' => [Kind::Note, $forget, '2026-12-20T08:30:00+00:00'],
            'kept-mail' => [Kind::Mail, $keep, '2026-12-20T08:15:00+00:00'],
        ];
        foreach ($decisions as $proposal => [$kind, $decision, $decidedAt]) {
            $candidate = self::mail($candidates, $proposal, $kind);
            $candidates->add($candidate);
            $candidates->save($candidate->decided($decision, new DateTimeImmutable($decidedAt), null, null));
        }
        $held = self::mail($candidates, 'held-mail', Kind::Mail);
        $candidates->add($held);
        $candidates->save($held->held(
            Decision::hold('no rule', [$keep, $forget]),
            new DateTimeImmutable('2026-12-19'),
        ));
        $candidates->add(self::mail($candidates, 'waiting-mail', Kind::Mail));
        $names = self::names(...);

        self::assertSame(['old-mail', 'newer-mail'], self::names($candidates->forgottenMailBefore(
            new DateTimeImmutable('2026-12-21'),
            10,
        )));
        self::assertSame(['old-mail'], self::names($candidates->forgottenMailBefore(
            new DateTimeImmutable('2026-12-21'),
            1,
        )));
        self::assertSame(['old-mail'], self::names($candidates->forgottenMailBefore(
            new DateTimeImmutable('2026-12-20T08:30:00+00:00'),
            10,
        )));

        $old = $candidates->byProposalId('old-mail');
        self::assertNotNull($old);
        $candidates->save($old->emptied());

        self::assertSame(['newer-mail'], self::names($candidates->forgottenMailBefore(
            new DateTimeImmutable('2026-12-21'),
            10,
        )));
        $reduced = $candidates->byProposalId('old-mail');
        self::assertSame('hub://mail/record-old-mail', $reduced?->message->title);
        self::assertSame([], $reduced->message->properties);
        self::assertNull($reduced->message->sender());
    }

    /** @param Closure(): Made $make */
    #[DataProvider('stores')]
    public function testAForgottenMailTitledAsItsAddressIsGivenUntilItIsReduced(Closure $make): void
    {
        [$candidates] = $make();
        $mail = self::mail($candidates, 'odd-mail', Kind::Mail, 'hub://mail/record-odd-mail');
        $candidates->add($mail);
        $forgotten = $mail->decided(
            Decision::forget(['no rule keeps it']),
            new DateTimeImmutable('2026-12-20T08:00:00+00:00'),
            null,
            null,
        );
        $candidates->save($forgotten);
        $later = new DateTimeImmutable('2026-12-21');

        self::assertSame(['odd-mail'], self::names($candidates->forgottenMailBefore($later, 10)));

        $candidates->save($forgotten->emptied());

        self::assertSame([], self::names($candidates->forgottenMailBefore($later, 10)));
    }

    /**
     * @param list<Candidate> $found
     * @return list<string>
     */
    private static function names(array $found): array
    {
        return array_map(static fn (Candidate $c): string => $c->proposalId, $found);
    }

    private static function mail(
        Candidates $candidates,
        string $proposalId,
        Kind $kind,
        string $title = 'Weekly news',
    ): Candidate {
        return Candidate::arrived(
            $candidates->nextId(),
            Mind::Owner,
            $proposalId,
            'mail',
            "record-{$proposalId}",
            new CandidateMessage(
                Change::Observed,
                $kind,
                $title,
                null,
                null,
                null,
                ['from' => ['address' => 'digest@news.example.com']],
                CandidateMessage::addressOf('mail', "record-{$proposalId}"),
                ['subject' => 'Weekly news'],
                [],
                null,
            ),
            hash('sha256', $proposalId),
            new DateTimeImmutable('2026-12-19T08:00:00+00:00'),
        );
    }

    private static function candidate(
        Candidates $candidates,
        string $proposalId,
        string $service,
        string $recordId,
        string $arrivedAt,
    ): Candidate {
        $shape = Shape::geometry('Point', [19.04, 47.5], 'shape');
        if ($shape instanceof InvalidValue) {
            throw new LogicException($shape->problem);
        }

        return Candidate::arrived(
            $candidates->nextId(),
            Mind::Owner,
            $proposalId,
            $service,
            $recordId,
            new CandidateMessage(
                Change::Observed,
                Kind::Note,
                'Water meter',
                new DateTimeImmutable('2026-12-20T07:00:00+01:00'),
                new DateTimeImmutable('2026-12-20T07:30:00+01:00'),
                $shape,
                ['reading' => 123.5],
                CandidateMessage::addressOf($service, $recordId),
                ['subject' => 'Water meter'],
                ['the meter'],
                'read it today',
            ),
            hash('sha256', $proposalId),
            new DateTimeImmutable($arrivedAt),
        );
    }
}
