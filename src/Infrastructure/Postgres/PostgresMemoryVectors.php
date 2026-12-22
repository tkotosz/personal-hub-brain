<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Meaning\Embedding;
use App\Domain\Meaning\MemoryVectors;
use App\Domain\Meaning\StaleMemory;
use App\Domain\Memory\Id;
use App\Domain\Memory\Kind;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\Mind;
use PDO;
use RuntimeException;

/**
 * The memories' vectors in PostgreSQL (migrations/008-search-by-meaning.sql): a trigger on
 * memory_search marks a vector stale with a change number; a vector is kept, confirmed or removed
 * only while that number is still the one `stale()` read.
 */
final readonly class PostgresMemoryVectors implements MemoryVectors
{
    private const string STALE = <<<'SQL'
        SELECT v.mind, v.memory_id, v.stale::text AS stale, v.text_hash, v.model_version,
            CASE WHEN m.deleted_at IS NULL THEN m.kind END AS kind, m.title, m.properties::text AS properties,
            array_to_json(s.aliases)::text AS aliases, s.notes, coalesce(m.evidence, '') AS evidence
        FROM memory_vectors v
        LEFT JOIN memories m ON m.mind = v.mind AND m.id = v.memory_id
        LEFT JOIN memory_search s ON s.mind = v.mind AND s.memory_id = v.memory_id
        WHERE v.stale IS NOT NULL
        ORDER BY v.stale DESC
        LIMIT :most
        SQL;

    public function __construct(private PDO $pdo)
    {
    }

    public function stale(int $most): array
    {
        $statement = $this->pdo->prepare(self::STALE);
        $statement->execute(['most' => (string) $most]);

        return array_map(self::staleMemory(...), PostgresRows::fetched($statement));
    }

    public function keep(StaleMemory $memory, string $hash, Embedding $embedding): void
    {
        $this->pdo->prepare(
            'UPDATE memory_vectors SET model_version = :model, text_hash = :hash, vector = CAST(:vector AS vector),'
            . ' stale = CASE WHEN stale = :change THEN NULL ELSE stale END'
            . ' WHERE mind = :mind AND memory_id = :id',
        )->execute([
            'model' => $embedding->model,
            'hash' => $hash,
            'vector' => self::literal($embedding->vector->values),
            'change' => (string) $memory->change,
            'mind' => $memory->memory->mind->value,
            'id' => $memory->memory->id->asString(),
        ]);
    }

    public function unchanged(StaleMemory $memory): void
    {
        $this->pdo->prepare(
            'UPDATE memory_vectors SET stale = NULL WHERE mind = :mind AND memory_id = :id AND stale = :change',
        )->execute(self::key($memory));
    }

    public function remove(StaleMemory $memory): void
    {
        $this->pdo->prepare('DELETE FROM memory_vectors WHERE mind = :mind AND memory_id = :id AND stale = :change')
            ->execute(self::key($memory));
    }

    public function markAllStale(): int
    {
        $marked = $this->pdo->exec(
            "INSERT INTO memory_vectors (mind, memory_id, stale)"
            . " SELECT mind, memory_id, nextval('memory_vector_changes') FROM memory_search"
            . ' ORDER BY happened_from NULLS FIRST'
            . ' ON CONFLICT (mind, memory_id) DO UPDATE SET stale = EXCLUDED.stale, text_hash = NULL',
        );

        return $marked === false ? throw new RuntimeException('The vectors could not be marked stale') : $marked;
    }

    /**
     * pgvector's text form of a vector: `[0.1,0.2]`.
     *
     * @param list<float> $values
     */
    public static function literal(array $values): string
    {
        return '[' . implode(',', array_map(static fn (float $value): string => (string) $value, $values)) . ']';
    }

    /** @return array{mind: string, id: string, change: string} */
    private static function key(StaleMemory $memory): array
    {
        return [
            'mind' => $memory->memory->mind->value,
            'id' => $memory->memory->id->asString(),
            'change' => (string) $memory->change,
        ];
    }

    /** @param array<string, string|null> $row */
    private static function staleMemory(array $row): StaleMemory
    {
        $id = Id::from(self::text($row, 'memory_id'));
        $kind = $row['kind'] ?? null;

        return new StaleMemory(
            new MemoryRef(Mind::from(self::text($row, 'mind')), $id instanceof Id
                ? $id
                : throw new RuntimeException('A memory id that is not one')),
            (int) self::text($row, 'stale'),
            $kind === null ? null : Kind::from($kind),
            $row['title'] ?? '',
            array_values(array_filter(self::decoded($row['aliases'] ?? null), is_string(...))),
            $row['notes'] ?? '',
            $row['evidence'] ?? '',
            self::properties($row['properties'] ?? null),
            $row['text_hash'] ?? null,
            $row['model_version'] ?? null,
        );
    }

    /**
     * @param array<string, string|null> $row
     * @return non-empty-string
     */
    private static function text(array $row, string $column): string
    {
        $value = $row[$column] ?? null;

        return $value === null || $value === '' ? throw new RuntimeException("The database gave no {$column}") : $value;
    }

    /** @return array<string, mixed> */
    private static function properties(?string $json): array
    {
        $properties = [];
        foreach (self::decoded($json) as $name => $value) {
            $properties[(string) $name] = $value;
        }

        return $properties;
    }

    /** @return array<mixed> */
    private static function decoded(?string $json): array
    {
        return $json === null ? [] : PostgresRows::decoded($json);
    }
}
