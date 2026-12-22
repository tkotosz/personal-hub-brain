<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Application\ListMemories\ReadModel\ListFilters;
use App\Application\ListMemories\ReadModel\MemoryList;
use App\Application\ListMemories\ReadModel\MemoryPage;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\Id;
use App\Domain\Memory\Memory;
use App\Domain\Memory\Moment;
use PDO;

/** ListMemories' read model in PostgreSQL: the owner's memories of a kind, the latest start first. */
final readonly class PostgresMemoryList implements MemoryList
{
    /** A memory's place in the list, the highest first; one without a time comes last. */
    private const string PLACE = "coalesce(happened_from, '-infinity'), recorded_at, id";
    private const string LATEST_FIRST = "coalesce(happened_from, '-infinity') DESC, recorded_at DESC, id DESC";

    private PostgresRows $rows;

    public function __construct(private PDO $pdo)
    {
        $this->rows = new PostgresRows($pdo);
    }

    public function page(ListFilters $filters, int $first, ?Id $after): MemoryPage
    {
        $where = "mind = 'owner' AND kind = ? AND deleted_at IS NULL";
        $parameters = [$filters->kind->value];
        if ($filters->from !== null) {
            $where .= ' AND happened_to >= ?::timestamptz';
            $parameters[] = Moment::write($filters->from);
        }
        if ($filters->to !== null) {
            $where .= ' AND happened_from <= ?::timestamptz';
            $parameters[] = Moment::write($filters->to);
        }
        $total = $this->total($where, $parameters);
        if ($after !== null) {
            $where .= ' AND (' . self::PLACE . ') < (SELECT ' . self::PLACE
                . " FROM memories WHERE mind = 'owner' AND id = ?::uuid)";
            $parameters[] = $after->asString();
        }
        $found = $this->rows->read(
            Table::Memories,
            "{$where} ORDER BY " . self::LATEST_FIRST . ' LIMIT ' . ($first + 1),
            $parameters,
        );

        return new MemoryPage(
            array_map(
                static fn (array $row): Memory => PostgresRows::made(Memory::fromRow($row)),
                array_slice($found, 0, $first),
            ),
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
}
