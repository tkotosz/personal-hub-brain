<?php

declare(strict_types=1);

namespace App\Domain\Voting;

use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\Moment;
use App\Domain\Memory\Row;
use DateTimeImmutable;

/**
 * One vote on a memory, by the owner or by an agent: its points (below 0 for a vote down) and why. It
 * fades: it counts half after `HALVED_AFTER_DAYS`, and nothing after `FORGOTTEN_AFTER_DAYS`.
 */
final readonly class Vote
{
    public const int HALVED_AFTER_DAYS = 60;
    public const int FORGOTTEN_AFTER_DAYS = 365;
    public const int LONGEST_REASON = 300;
    /** How many votes up a memory moved in from elsewhere may start with. */
    public const int MOST_STARTING = 5;
    /** The owner votes rarely, an agent in every conversation. */
    private const float OF_THE_OWNER = 3.0;
    private const float OF_AN_AGENT = 1.0;
    private const float OF_AN_OPENING = 0.2;
    private const int SECONDS_A_DAY = 86_400;

    private function __construct(
        public MemoryRef $memory,
        public Maker $by,
        public VoteKind $kind,
        public float $points,
        public ?string $reason,
        public DateTimeImmutable $at,
    ) {
    }

    /** Up: it helped. Down: it was loaded or found, and did not. */
    public static function cast(
        MemoryRef $memory,
        Maker $by,
        bool $up,
        ?string $reason,
        DateTimeImmutable $at,
    ): self|InvalidValue {
        $points = $by === Maker::Owner ? self::OF_THE_OWNER : self::OF_AN_AGENT;

        return self::explained($memory, $by, VoteKind::Vote, $up ? $points : -$points, $reason, $at);
    }

    /** Several votes up at once, for a memory that mattered before it was moved in. */
    public static function starting(
        MemoryRef $memory,
        Maker $by,
        int $votes,
        ?string $reason,
        DateTimeImmutable $at,
    ): self|InvalidValue {
        return $votes < 1 || $votes > self::MOST_STARTING
            ? new InvalidValue('starting', 'is not 1 to ' . self::MOST_STARTING)
            : self::explained($memory, $by, VoteKind::Starting, (float) $votes, $reason, $at);
    }

    public static function opened(MemoryRef $memory, Maker $by, DateTimeImmutable $at): self
    {
        return new self($memory, $by, VoteKind::Opened, self::OF_AN_OPENING, null, $at);
    }

    /** From when votes still count at this moment. */
    public static function countingSince(DateTimeImmutable $now): DateTimeImmutable
    {
        return $now->modify('-' . self::FORGOTTEN_AFTER_DAYS . ' days');
    }

    /** What it counts at this moment. */
    public function pointsAt(DateTimeImmutable $now): float
    {
        $days = max(0, $now->getTimestamp() - $this->at->getTimestamp()) / self::SECONDS_A_DAY;

        return $days > self::FORGOTTEN_AFTER_DAYS ? 0.0 : $this->points * 0.5 ** ($days / self::HALVED_AFTER_DAYS);
    }

    /** The day it was cast, in UTC: a voter has one vote of a kind on a memory a day. */
    public function day(): string
    {
        return substr(Moment::write($this->at), 0, 10);
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self|InvalidValue
    {
        $mind = Row::mind($row, 'mind');
        if ($mind instanceof InvalidValue) {
            return $mind;
        }
        $id = Row::id($row, 'memory_id');
        if ($id instanceof InvalidValue) {
            return $id;
        }
        $by = Row::maker($row, 'cast_by');
        if ($by instanceof InvalidValue) {
            return $by;
        }
        $kind = VoteKind::tryFrom(is_string($row['kind'] ?? null) ? $row['kind'] : '');
        if ($kind === null) {
            return new InvalidValue('kind', 'is not a kind of vote: vote, starting or opened');
        }
        $points = $row['points'] ?? null;
        if (!is_float($points)) {
            return new InvalidValue('points', 'is not a number');
        }
        $reason = Row::optionalText($row, 'reason');
        if ($reason instanceof InvalidValue) {
            return $reason;
        }
        $at = Row::moment($row, 'cast_at');

        return $at instanceof InvalidValue
            ? $at
            : new self(new MemoryRef($mind, $id), $by, $kind, $points, $reason, $at);
    }

    private static function explained(
        MemoryRef $memory,
        Maker $by,
        VoteKind $kind,
        float $points,
        ?string $reason,
        DateTimeImmutable $at,
    ): self|InvalidValue {
        $reason = trim($reason ?? '');

        return mb_strlen($reason) > self::LONGEST_REASON
            ? new InvalidValue('reason', 'is longer than ' . self::LONGEST_REASON . ' characters')
            : new self($memory, $by, $kind, $points, $reason === '' ? null : $reason, $at);
    }
}
