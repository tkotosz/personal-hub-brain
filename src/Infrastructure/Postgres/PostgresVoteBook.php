<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Memory\Moment;
use App\Domain\Voting\Vote;
use App\Domain\Voting\VoteBook;
use DateTimeImmutable;
use PDO;

/** The votes on memories, in PostgreSQL (migrations/011-votes.sql). */
final readonly class PostgresVoteBook implements VoteBook
{
    public function __construct(private PDO $pdo)
    {
    }

    public function keep(Vote $vote): void
    {
        $this->pdo->prepare(
            'INSERT INTO votes (mind, memory_id, cast_by, kind, day, points, reason, cast_at)'
            . ' VALUES (?, ?::uuid, ?, ?, ?::date, ?::double precision, ?, ?::timestamptz)'
            . ' ON CONFLICT (mind, memory_id, cast_by, kind, day) DO UPDATE SET points = excluded.points,'
            . ' reason = excluded.reason, cast_at = excluded.cast_at',
        )->execute([
            $vote->memory->mind->value,
            $vote->memory->id->asString(),
            $vote->by->value,
            $vote->kind->value,
            $vote->day(),
            (string) $vote->points,
            $vote->reason,
            Moment::write($vote->at),
        ]);
    }

    public function since(DateTimeImmutable $moment): array
    {
        $statement = $this->pdo->prepare(
            'SELECT mind, memory_id::text, cast_by, kind, points::text, reason, cast_at::text FROM votes'
            . ' WHERE cast_at >= ?::timestamptz'
            . ' ORDER BY votes.cast_at DESC, mind, votes.memory_id, cast_by, kind',
        );
        $statement->execute([Moment::write($moment)]);

        return array_map(
            static fn (array $row): Vote => PostgresRows::made(Vote::fromRow([
                ...$row,
                'points' => (float) $row['points'],
            ])),
            PostgresRows::fetched($statement),
        );
    }
}
