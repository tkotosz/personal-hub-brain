<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Application\ListMemories\ReadModel\ListedMemory;
use App\Application\ListMemories\ReadModel\ListFilters;
use App\Application\ListMemories\ReadModel\ListOrder;
use App\Application\ListMemories\ReadModel\MemoryList;
use App\Application\ListMemories\ReadModel\MemoryPage;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\Id;
use App\Domain\Memory\Memory;
use App\Domain\Memory\Mind;
use App\Domain\Memory\Moment;
use PDO;

use function Safe\json_encode;

/** ListMemories' read model in PostgreSQL: a mind's memories, the latest start or the highest score first. */
final readonly class PostgresMemoryList implements MemoryList
{
    /** What a memory's place in the list is made of, each the highest first; one without a time comes last. */
    private const string LATEST = "coalesce(happened_from, '-infinity')";
    /** The scores are one parameter, a JSON object by id: the domain counts them, not this query. */
    private const string SCORE = 'coalesce((?::jsonb ->> id::text)::double precision, 0)';
    private const string NEWEST = 'coalesce(happened_from, recorded_at)';

    private PostgresRows $rows;

    public function __construct(private PDO $pdo)
    {
        $this->rows = new PostgresRows($pdo);
    }

    public function page(
        ListFilters $filters,
        ListOrder $order,
        array $scores,
        array $reached,
        int $first,
        ?Id $after,
    ): MemoryPage {
        $where = 'mind = ? AND deleted_at IS NULL';
        $parameters = [$filters->mind->value];
        if ($filters->kind !== null) {
            $where .= ' AND kind = ?';
            $parameters[] = $filters->kind->value;
        }
        if ($filters->from !== null) {
            $where .= ' AND happened_to >= ?::timestamptz';
            $parameters[] = Moment::write($filters->from);
        }
        if ($filters->to !== null) {
            $where .= ' AND happened_from <= ?::timestamptz';
            $parameters[] = Moment::write($filters->to);
        }
        $total = $this->total($where, $parameters);
        $place = match ($order) {
            ListOrder::Latest => [self::LATEST, 'recorded_at', 'id'],
            ListOrder::Score => [self::SCORE, self::NEWEST, 'recorded_at', 'id'],
        };
        $scored = $order === ListOrder::Score ? [json_encode((object) $scores)] : [];
        if ($after !== null) {
            $where .= sprintf(
                ' AND (%1$s) < (SELECT %1$s FROM memories WHERE mind = ? AND id = ?::uuid)',
                implode(', ', $place),
            );
            $parameters = [...$parameters, ...$scored, ...$scored, $filters->mind->value, $after->asString()];
        }
        $found = $this->rows->read(
            Table::Memories,
            "{$where} ORDER BY " . implode(' DESC, ', $place) . ' DESC LIMIT ' . ($first + 1),
            [...$parameters, ...$scored],
        );
        $memories = array_map(
            static fn (array $row): Memory => PostgresRows::made(Memory::fromRow($row)),
            array_slice($found, 0, $first),
        );
        $links = $this->links($filters->mind, $memories, $reached);

        return new MemoryPage(
            array_map(static function (Memory $memory) use ($scores, $links): ListedMemory {
                $id = $memory->ref->id->asString();

                return new ListedMemory($memory, $scores[$id] ?? 0.0, $links[$id] ?? 0);
            }, $memories),
            count($found) > $first,
            $total,
        );
    }

    /** @param list<string> $parameters */
    private function total(string $where, array $parameters): int
    {
        $count = $this->pdo->prepare("SELECT count(*)::text AS total FROM memories WHERE {$where}");
        $count->execute($parameters);

        return (int) (PostgresRows::fetched($count)[0]['total'] ?? 0);
    }

    /**
     * How many links each of the mind's memories has, both ways, to one not deleted in a mind reached.
     *
     * @param list<Memory> $memories
     * @param non-empty-list<Mind> $reached
     * @return array<string, int> by the memory's id; none is left out
     */
    private function links(Mind $mind, array $memories, array $reached): array
    {
        if ($memories === []) {
            return [];
        }
        $ids = implode(',', array_map(static fn (Memory $memory): string => $memory->ref->id->asString(), $memories));
        $count = $this->pdo->prepare(<<<'SQL'
            SELECT ends.id::text AS id, count(*)::text AS links
            FROM (
                SELECT from_id AS id, to_mind AS other_mind, to_id AS other_id
                FROM memory_links WHERE mind = ? AND from_id = ANY (string_to_array(?, ',')::uuid[])
                UNION ALL
                SELECT to_id, mind, from_id
                FROM memory_links WHERE to_mind = ? AND to_id = ANY (string_to_array(?, ',')::uuid[])
            ) AS ends
            JOIN memories AS other ON other.mind = ends.other_mind AND other.id = ends.other_id
            WHERE other.deleted_at IS NULL AND other.mind = ANY (string_to_array(?, ','))
            GROUP BY ends.id
            SQL);
        $count->execute([$mind->value, $ids, $mind->value, $ids, PostgresRows::mindNames($reached)]);
        $links = [];
        foreach (PostgresRows::fetched($count) as $row) {
            $links[(string) $row['id']] = (int) $row['links'];
        }

        return $links;
    }
}
