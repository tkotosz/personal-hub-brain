<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Voting;

use App\Domain\Memory\Id;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\Mind;
use App\Domain\Voting\Vote;
use App\Domain\Voting\VotedMemory;
use App\Domain\Voting\VoteKind;
use App\Tests\Support\TestRows;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

final class VoteTest extends TestCase
{
    /** @return iterable<string, array{string, float}> */
    public static function moments(): iterable
    {
        yield 'when it is cast' => ['2026-01-01T12:00:00Z', 4.0];
        yield 'before it is cast, by a clock that is behind' => ['2025-12-01T12:00:00Z', 4.0];
        yield 'after 30 days' => ['2026-01-31T12:00:00Z', 2.8284];
        yield 'after 60 days' => ['2026-03-02T12:00:00Z', 2.0];
        yield 'after 120 days' => ['2026-05-01T12:00:00Z', 1.0];
        yield 'after a year to the second' => ['2027-01-01T12:00:00Z', 0.059];
        yield 'after more than a year' => ['2027-01-01T12:00:01Z', 0.0];
    }

    #[DataProvider('moments')]
    public function testAVoteFades(string $moment, float $points): void
    {
        $vote = Vote::starting(self::memory(1), Maker::Claude, 4, null, new DateTimeImmutable('2026-01-01T12:00:00Z'));

        self::assertInstanceOf(Vote::class, $vote);
        self::assertEqualsWithDelta($points, $vote->pointsAt(new DateTimeImmutable($moment)), 0.0001);
    }

    public function testVotesCountForAYear(): void
    {
        self::assertEquals(
            new DateTimeImmutable('2025-12-20T10:00:00Z'),
            Vote::countingSince(new DateTimeImmutable('2026-12-20T10:00:00Z')),
        );
    }

    public function testItsDayIsTheOneInUtc(): void
    {
        $vote = Vote::opened(self::memory(1), Maker::Claude, new DateTimeImmutable('2026-12-21T00:30:00+01:00'));

        self::assertSame('2026-12-20', $vote->day());
    }

    public function testAnEmptyReasonIsNone(): void
    {
        $at = new DateTimeImmutable('2026-12-20T10:00:00Z');
        $blank = Vote::cast(self::memory(1), Maker::Claude, true, "  \n", $at);
        $padded = Vote::cast(self::memory(1), Maker::Claude, true, ' it helped ', $at);

        self::assertInstanceOf(Vote::class, $blank);
        self::assertInstanceOf(Vote::class, $padded);
        self::assertNull($blank->reason);
        self::assertSame('it helped', $padded->reason);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function brokenRows(): iterable
    {
        yield 'no mind' => [['mind' => 'nobody'], 'mind is not a mind: owner, claude, chatgpt, gemini or muse'];
        yield 'no id' => [['memory_id' => '1'], 'memory_id is not a UUID'];
        yield 'no voter' => [
            ['cast_by' => 'x'],
            'cast_by is not a maker: owner, claude, chatgpt, gemini, muse, automations or system',
        ];
        yield 'no kind' => [['kind' => 'x'], 'kind is not a kind of vote: vote, starting or opened'];
        yield 'a kind that is no text' => [['kind' => 1], 'kind is not a kind of vote: vote, starting or opened'];
        yield 'no points' => [['points' => '1'], 'points is not a number'];
        yield 'a reason that is no text' => [['reason' => 1], 'reason is not text'];
        yield 'no moment' => [['cast_at' => 'at tea time'], 'cast_at is not a date and time'];
    }

    /** @param array<string, mixed> $with */
    #[DataProvider('brokenRows')]
    public function testARowThatIsNotAVoteIsRefused(array $with, string $problem): void
    {
        $refused = Vote::fromRow([...self::row(), ...$with]);

        self::assertInstanceOf(InvalidValue::class, $refused);
        self::assertSame($problem, "{$refused->field} {$refused->problem}");
    }

    public function testARowIsReadAsItWasKept(): void
    {
        $vote = Vote::fromRow(self::row());

        self::assertInstanceOf(Vote::class, $vote);
        self::assertSame('claude/00000000-0000-7000-8000-000000000001', $vote->memory->asString());
        self::assertSame(
            [Maker::Owner, VoteKind::Vote, -3.0, 'not about tea'],
            [$vote->by, $vote->kind, $vote->points, $vote->reason],
        );
        self::assertEquals(new DateTimeImmutable('2026-12-20T10:00:00Z'), $vote->at);
    }

    public function testMemoriesAreRankedByTheSumOfTheirVotesThenById(): void
    {
        $now = new DateTimeImmutable('2026-12-20T10:00:00Z');
        $vote = static fn (int $memory, float $points): Vote => self::made(Vote::fromRow([
            ...self::row(),
            'memory_id' => self::memory($memory)->id->asString(),
            'points' => $points,
        ]));
        $votes = [$vote(3, 1.0), $vote(1, 1.0), $vote(2, 3.0), $vote(4, 2.0), $vote(2, -1.5)];

        $ranked = VotedMemory::ranked($votes, $now);

        self::assertSame(
            [[4, 2.0], [2, 1.5], [1, 1.0], [3, 1.0]],
            array_map(static fn (VotedMemory $voted): array => [
                (int) substr($voted->memory->asString(), -1),
                $voted->score,
            ], $ranked),
        );
        self::assertSame([$votes[2], $votes[4]], $ranked[1]->votes);
        self::assertSame([], VotedMemory::ranked([], $now));
    }

    /** @return array<string, mixed> */
    private static function row(): array
    {
        return [
            'mind' => 'claude',
            'memory_id' => '00000000-0000-7000-8000-000000000001',
            'cast_by' => 'owner',
            'kind' => 'vote',
            'points' => -3.0,
            'reason' => 'not about tea',
            'cast_at' => '2026-12-20T10:00:00+00:00',
        ];
    }

    private static function made(Vote|InvalidValue $vote): Vote
    {
        self::assertInstanceOf(Vote::class, $vote);

        return $vote;
    }

    private static function memory(int $n): MemoryRef
    {
        return new MemoryRef(Mind::Claude, self::id($n));
    }

    private static function id(int $n): Id
    {
        return TestRows::id("00000000-0000-7000-8000-00000000000{$n}");
    }
}
