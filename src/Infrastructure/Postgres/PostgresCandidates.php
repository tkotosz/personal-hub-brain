<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\ChangeLog\Announcements;
use App\Domain\Intake\Candidate;
use App\Domain\Intake\CandidateMessage;
use App\Domain\Intake\Candidates;
use App\Domain\Intake\CandidateState;
use App\Domain\Intake\Decision;
use App\Domain\Intake\HeldPosition;
use App\Domain\Memory\Id;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Mind;
use App\Domain\Memory\Moment;
use App\Infrastructure\Uuid7;
use DateTimeImmutable as PhpDateTime;
use JsonException;
use PDO;
use Psr\Clock\ClockInterface;
use RuntimeException;
use Safe\DateTimeImmutable;
use Tkotosz\CloudEventsOutbox\EventRecorder;

/**
 * Candidates in PostgreSQL (migrations/006-intake.sql): the message and decision as JSON. Adding
 * one announces `brain.proposal.received` in the outbox, in the same transaction; a proposal id
 * already held is not inserted (`ON CONFLICT DO NOTHING`, which also settles two identical
 * proposals made at once: the second finds the first).
 */
final readonly class PostgresCandidates implements Candidates
{
    private const string COLUMNS = 'id, mind, proposal_id, service, record_id, message, payload_hash, arrived_at,'
        . ' state, decision, decided_at, action_id, memory_id, error';

    public function __construct(private PDO $pdo, private ClockInterface $clock, private EventRecorder $events)
    {
    }

    public function nextId(): Id
    {
        return self::id(Uuid7::at($this->clock->now()));
    }

    public function add(Candidate $candidate): ?Candidate
    {
        return Transaction::run($this->pdo, fn (): ?Candidate => $this->insert($candidate));
    }

    /** Inserted and announced, or the candidate that holds the proposal id, in the open transaction. */
    private function insert(Candidate $candidate): ?Candidate
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO candidates (' . self::COLUMNS . ') VALUES (?::uuid, ?, ?, ?, ?, ?::jsonb, ?, ?::timestamptz,'
            . ' ?, ?::jsonb, ?::timestamptz, ?::uuid, ?::uuid, ?) ON CONFLICT (proposal_id) DO NOTHING',
        );
        $statement->execute([
            $candidate->id->asString(),
            $candidate->mind->value,
            $candidate->proposalId,
            $candidate->service,
            $candidate->recordId,
            self::json($candidate->message->toJson()),
            $candidate->payloadHash,
            Moment::write($candidate->arrivedAt),
            ...self::decided($candidate),
        ]);
        if ($statement->rowCount() === 0) {
            return $this->byProposalId($candidate->proposalId)
                ?? throw new RuntimeException('A proposal id taken and then gone');
        }
        $announcement = Announcements::proposalReceived($candidate->proposalId, $candidate->id);
        $this->events->record($announcement->type, $announcement->subject, $announcement->data);

        return null;
    }

    public function save(Candidate $candidate): void
    {
        $this->pdo->prepare(
            'UPDATE candidates SET state = ?, decision = ?::jsonb, decided_at = ?::timestamptz, action_id = ?::uuid,'
            . ' memory_id = ?::uuid, error = ?, message = ?::jsonb WHERE id = ?::uuid',
        )->execute([
            ...self::decided($candidate),
            self::json($candidate->message->toJson()),
            $candidate->id->asString(),
        ]);
    }

    public function claim(Candidate $candidate): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT id::text AS found FROM candidates WHERE id = ?::uuid AND state = ? FOR UPDATE',
        );
        $statement->execute([$candidate->id->asString(), $candidate->state->value]);

        return PostgresRows::fetched($statement) !== [];
    }

    public function newerOf(Candidate $candidate): ?Candidate
    {
        return $this->found(
            "state IN ('held', 'decided') AND service = ? AND record_id = ?"
            . ' AND (arrived_at, id) > (?::timestamptz, ?::uuid) ORDER BY arrived_at DESC, id DESC LIMIT 1',
            [
                $candidate->service,
                $candidate->recordId,
                Moment::write($candidate->arrivedAt),
                $candidate->id->asString(),
            ],
        )[0] ?? null;
    }

    public function byProposalId(string $proposalId): ?Candidate
    {
        return $this->found('proposal_id = ?', [$proposalId])[0] ?? null;
    }

    public function inState(CandidateState $state, ?string $service, int $most): array
    {
        return $this->found(
            'state = ?' . ($service === null ? '' : ' AND service = ?') . ' ORDER BY arrived_at, id LIMIT ?',
            [$state->value, ...($service === null ? [] : [$service]), $most],
        );
    }

    public function held(?string $service, ?HeldPosition $after, int $most): array
    {
        return $this->found(
            "state = 'held'" . ($service === null ? '' : ' AND service = ?')
            . ($after === null ? '' : ' AND (arrived_at, id) > (?::timestamptz, ?::uuid)')
            . ' ORDER BY arrived_at, id LIMIT ?',
            [
                ...($service === null ? [] : [$service]),
                ...($after === null ? [] : [Moment::write($after->arrivedAt), $after->id->asString()]),
                $most,
            ],
        );
    }

    public function countHeld(?string $service): int
    {
        $statement = $this->pdo->prepare(
            "SELECT count(*)::text AS total FROM candidates WHERE state = 'held'"
            . ($service === null ? '' : ' AND service = ?'),
        );
        $statement->execute($service === null ? [] : [$service]);
        $total = PostgresRows::fetched($statement)[0]['total'] ?? null;

        return is_string($total) ? (int) $total : throw new RuntimeException('The database gave no count');
    }

    public function heldOf(string $service, string $recordId): array
    {
        return $this->found(
            'state = ? AND service = ? AND record_id = ? ORDER BY arrived_at, id',
            [CandidateState::Held->value, $service, $recordId],
        );
    }

    public function forgottenMailBefore(PhpDateTime $before, int $most): array
    {
        return $this->found(
            "state = 'decided' AND decision->>'outcome' = 'forget' AND message->>'kind' = 'mail'"
            // what CandidateMessage::isEmptied() says: something is left to drop (a decided one has no evidence)
            . " AND (message->>'title' <> message->>'address' OR message->'aliases' IS NOT NULL"
            . " OR message->'properties' NOT IN ('{}', '[]') OR message->'small_copy' NOT IN ('{}', '[]'))"
            . ' AND decided_at < ?::timestamptz'
            . ' ORDER BY decided_at, id LIMIT ?',
            [Moment::write($before), $most],
        );
    }

    /**
     * @param list<string|int> $parameters
     * @return list<Candidate>
     */
    private function found(string $where, array $parameters): array
    {
        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . " FROM candidates WHERE {$where}");
        $statement->execute($parameters);

        return array_map(self::candidate(...), PostgresRows::fetched($statement));
    }

    /** @return list<string|null> state, decision, decided_at, action_id, memory_id, error */
    private static function decided(Candidate $candidate): array
    {
        return [
            $candidate->state->value,
            $candidate->decision === null ? null : self::json($candidate->decision->toJson()),
            $candidate->decidedAt === null ? null : Moment::write($candidate->decidedAt),
            $candidate->actionId?->asString(),
            $candidate->memoryId?->asString(),
            $candidate->error,
        ];
    }

    /** @param array<string, string|null> $row */
    private static function candidate(array $row): Candidate
    {
        $message = CandidateMessage::fromJson(self::decode(self::text($row, 'message')));
        $decision = ($row['decision'] ?? null) === null ? null : Decision::fromJson(self::decode($row['decision']));
        if ($message instanceof InvalidValue || $decision instanceof InvalidValue) {
            throw new RuntimeException('A candidate kept with a message or decision that is not one');
        }
        $action = $row['action_id'] ?? null;
        $memory = $row['memory_id'] ?? null;

        return new Candidate(
            self::id(self::text($row, 'id')),
            Mind::from(self::text($row, 'mind')),
            self::text($row, 'proposal_id'),
            self::text($row, 'service'),
            self::text($row, 'record_id'),
            $message,
            self::text($row, 'payload_hash'),
            new DateTimeImmutable(self::text($row, 'arrived_at')),
            CandidateState::from(self::text($row, 'state')),
            $decision,
            ($row['decided_at'] ?? null) === null ? null : new DateTimeImmutable($row['decided_at']),
            $action === null ? null : self::id($action),
            $memory === null ? null : self::id($memory),
            $row['error'] ?? null,
        );
    }

    /** @param array<string, string|null> $row */
    private static function text(array $row, string $column): string
    {
        return $row[$column] ?? throw new RuntimeException("The database gave no {$column}");
    }

    /** @param array<string, mixed> $value */
    private static function json(array $value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        } catch (JsonException $e) {
            throw new RuntimeException('A candidate that is not JSON', previous: $e);
        }
    }

    /** @return array<mixed> */
    private static function decode(string $json): array
    {
        try {
            $value = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException('A candidate kept with JSON that is not JSON', previous: $e);
        }

        return is_array($value) ? $value : [];
    }

    private static function id(string $id): Id
    {
        $made = Id::from($id);

        return $made instanceof Id ? $made : throw new RuntimeException("A candidate id that is not a UUID: {$id}");
    }
}
