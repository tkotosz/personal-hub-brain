<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\ChangeLog\Table;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Json;
use App\Domain\Memory\Mind;
use App\Domain\Memory\Shape;
use JsonException;
use PDO;
use PDOStatement;
use RuntimeException;

/**
 * Reading the memory store's tables (migrations/003-memory-store.sql) in the shape the change log
 * keeps their rows: moments in UTC with microseconds, JSON keys sorted, shapes as GeoJSON. The
 * memory store and every read model of the same tables read through it, so a row means the same
 * whoever reads it.
 */
final readonly class PostgresRows
{
    /** Each table's columns and what they hold: text, uuid, moment, json, boolean or shape. */
    public const array COLUMNS = [
        'memories' => [
            'mind' => 'text', 'id' => 'uuid', 'kind' => 'text', 'title' => 'text', 'why' => 'text',
            'applies_when' => 'text', 'origin' => 'text', 'origin_mind' => 'text', 'origin_id' => 'uuid',
            'evidence' => 'text', 'happened_from' => 'moment', 'happened_to' => 'moment',
            'happened_in_mind' => 'text', 'happened_in_id' => 'uuid', 'happened_shape' => 'shape',
            'recorded_at' => 'moment', 'recorded_in_mind' => 'text', 'recorded_in_id' => 'uuid',
            'recorded_shape' => 'shape', 'properties' => 'json', 'made_by' => 'text', 'deleted_at' => 'moment',
        ],
        'memory_notes' => [
            'mind' => 'text', 'id' => 'uuid', 'memory_id' => 'uuid', 'text' => 'text', 'made_by' => 'text',
            'written_at' => 'moment',
        ],
        'memory_references' => [
            'mind' => 'text', 'id' => 'uuid', 'memory_id' => 'uuid', 'address' => 'text', 'small_copy' => 'json',
            'gone_at' => 'moment', 'broken_at' => 'moment', 'made_by' => 'text', 'added_at' => 'moment',
        ],
        'memory_aliases' => [
            'mind' => 'text', 'id' => 'uuid', 'memory_id' => 'uuid', 'alias' => 'text', 'made_by' => 'text',
        ],
        'memory_links' => [
            'mind' => 'text', 'id' => 'uuid', 'from_id' => 'uuid', 'to_mind' => 'text', 'to_id' => 'uuid',
            'type' => 'text', 'status' => 'text', 'made_by' => 'text', 'made_at' => 'moment',
        ],
        'filter_rules' => [
            'mind' => 'text', 'id' => 'uuid', 'service' => 'text', 'kind' => 'text', 'sender' => 'text',
            'subject' => 'text', 'keep' => 'boolean', 'reason' => 'text', 'made_by' => 'text',
            'made_at' => 'moment',
        ],
    ];

    /** How a moment is read: as App\Domain\Memory\Moment writes it, in UTC with microseconds. */
    private const string MOMENT = 'YYYY-MM-DD"T"HH24:MI:SS.US"+00:00"';

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * The rows of a table that match the condition (SQL after `WHERE`, `?` for each parameter, an
     * `ORDER BY` and `LIMIT` allowed), as the change log keeps them.
     *
     * @param list<string|null> $parameters
     * @return list<array<string, mixed>>
     * @throws RuntimeException the database is down, or gave a value its column can't hold
     */
    public function read(Table $table, string $where, array $parameters): array
    {
        $columns = self::COLUMNS[$table->value];
        $read = [];
        foreach ($columns as $column => $type) {
            $read[] = match ($type) {
                'shape' => "ST_AsGeoJSON({$column}, 7) AS {$column}",
                'moment' => "to_char({$column} AT TIME ZONE 'UTC', '" . self::MOMENT . "') AS {$column}",
                'boolean' => "CASE WHEN {$column} THEN 'true' ELSE 'false' END AS {$column}",
                default => $column,
            };
        }
        $statement = $this->pdo->prepare('SELECT ' . implode(', ', $read) . " FROM {$table->value} WHERE {$where}");
        $statement->execute($parameters);
        $rows = [];
        foreach (self::fetched($statement) as $found) {
            $row = [];
            foreach ($columns as $column => $type) {
                $value = $found[$column] ?? null;
                $row[$column] = match (true) {
                    $value === null => null,
                    $type === 'json' => Json::object(self::decoded($value)),
                    $type === 'shape' => self::made(Shape::from($value, $column))->asGeoJson(),
                    $type === 'boolean' => $value === 'true',
                    default => $value,
                };
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * The rows a query gave, each value as text (PostgreSQL's own text form; ask for numbers as
     * text too, `count(*)::text`) or null.
     *
     * @return list<array<string, string|null>>
     * @throws RuntimeException a value that is not text
     */
    public static function fetched(PDOStatement $statement): array
    {
        $rows = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $found) {
            $row = [];
            foreach (is_array($found) ? $found : [] as $column => $value) {
                $row[(string) $column] = $value === null || is_string($value)
                    ? $value
                    : throw new RuntimeException("The database gave a value of {$column} that is not text");
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Minds as one parameter: `mind = ANY (string_to_array(?, ','))`.
     *
     * @param non-empty-list<Mind> $minds
     */
    public static function mindNames(array $minds): string
    {
        return implode(',', array_map(static fn (Mind $mind): string => $mind->value, $minds));
    }

    /**
     * JSON kept in the database, read back.
     *
     * @return array<mixed>
     * @throws RuntimeException it is not a JSON object or list
     */
    public static function decoded(string $json): array
    {
        try {
            $value = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException('JSON kept that is not JSON', previous: $e);
        }

        return is_array($value) ? $value : throw new RuntimeException('JSON kept that is not an object');
    }

    /**
     * What a row was made into, or an exception when the database kept a row that is not valid.
     *
     * @template T of object
     * @param T|InvalidValue $made
     * @return T
     * @throws RuntimeException
     */
    public static function made(object $made): object
    {
        return $made instanceof InvalidValue
            ? throw new RuntimeException("A row kept in the database is not valid: {$made->field} {$made->problem}")
            : $made;
    }
}
