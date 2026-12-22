<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Guidance\Guidance;
use App\Domain\Guidance\GuidanceBook;
use App\Domain\Memory\Json;
use App\Domain\Memory\MemoryRef;
use PDO;
use RuntimeException;

use function Safe\json_encode;

/** Which memories guide the agents, in PostgreSQL (migrations/009-guidance.sql). */
final readonly class PostgresGuidanceBook implements GuidanceBook
{
    private const string READ = 'SELECT mind, memory_id::text, role, asked_by, asked_at::text, approved::text,'
        . ' approved_at::text FROM guidance';

    public function __construct(private PDO $pdo)
    {
    }

    public function all(): array
    {
        return $this->read(self::READ . ' ORDER BY guidance.asked_at, guidance.memory_id', []);
    }

    public function of(MemoryRef $memory): ?Guidance
    {
        return $this->read(self::READ . ' WHERE mind = ? AND memory_id = ?::uuid', self::key($memory))[0] ?? null;
    }

    public function keep(Guidance $guidance): void
    {
        $row = $guidance->toRow();
        $approved = $guidance->approved?->toRow();
        $this->pdo->prepare(
            'INSERT INTO guidance (mind, memory_id, role, asked_by, asked_at, approved, approved_at)'
            . ' VALUES (?, ?::uuid, ?, ?, ?::timestamptz, ?::jsonb, ?::timestamptz)'
            . ' ON CONFLICT (mind, memory_id) DO UPDATE SET role = excluded.role, asked_by = excluded.asked_by,'
            . ' asked_at = excluded.asked_at, approved = excluded.approved, approved_at = excluded.approved_at',
        )->execute([
            ...self::key($guidance->memory),
            $row['role'],
            $row['asked_by'],
            $row['asked_at'],
            $approved === null ? null : json_encode($approved),
            $row['approved_at'],
        ]);
    }

    public function remove(MemoryRef $memory): void
    {
        $this->pdo->prepare('DELETE FROM guidance WHERE mind = ? AND memory_id = ?::uuid')
            ->execute(self::key($memory));
    }

    /**
     * @param list<string> $parameters
     * @return list<Guidance>
     * @throws RuntimeException the database is down, or gave a row that is not valid
     */
    private function read(string $query, array $parameters): array
    {
        $statement = $this->pdo->prepare($query);
        $statement->execute($parameters);

        return array_map(
            static fn (array $row): Guidance => PostgresRows::made(Guidance::fromRow([
                ...$row,
                'approved' => $row['approved'] === null
                    ? null
                    : Json::object(PostgresRows::decoded($row['approved'])),
            ])),
            PostgresRows::fetched($statement),
        );
    }

    /** @return list<string> */
    private static function key(MemoryRef $memory): array
    {
        return [$memory->mind->value, $memory->id->asString()];
    }
}
