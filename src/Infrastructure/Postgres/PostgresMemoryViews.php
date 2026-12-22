<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Application\GetMemory\ReadModel\LinkedMemory;
use App\Application\GetMemory\ReadModel\MemoryView;
use App\Application\GetMemory\ReadModel\MemoryViews;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\Alias;
use App\Domain\Memory\Link;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\Mind;
use App\Domain\Memory\Note;
use App\Domain\Memory\Reference;
use PDO;

/** GetMemory's read model in PostgreSQL: the memory store's tables, read through PostgresRows. */
final readonly class PostgresMemoryViews implements MemoryViews
{
    public function __construct(private PDO $pdo, private PostgresRows $rows)
    {
    }

    public function view(MemoryRef $memory, array $minds): ?MemoryView
    {
        $found = $this->memory($memory);
        if ($found === null) {
            return null;
        }
        $found = $found->pointingInto($minds);
        $of = [$memory->mind->value, $memory->id->asString()];
        $notes = array_map(
            static fn (array $row): Note => PostgresRows::made(Note::fromRow($row)),
            $this->rows->read(Table::Notes, 'mind = ? AND memory_id = ?::uuid ORDER BY written_at, id', $of),
        );
        $references = array_map(
            static fn (array $row): Reference => PostgresRows::made(Reference::fromRow($row)),
            $this->rows->read(Table::References, 'mind = ? AND memory_id = ?::uuid ORDER BY address', $of),
        );
        $aliases = array_map(
            static fn (array $row): Alias => PostgresRows::made(Alias::fromRow($row)),
            $this->rows->read(Table::Aliases, 'mind = ? AND memory_id = ?::uuid ORDER BY alias', $of),
        );
        $here = 'happened_in_mind = ? AND happened_in_id = ?::uuid AND deleted_at IS NULL'
            . " AND mind = ANY (string_to_array(?, ','))";
        $within = [...$of, PostgresRows::mindNames($minds)];
        $happenedHere = array_map(
            static fn (array $row): Memory => PostgresRows::made(Memory::fromRow($row)),
            $this->rows->read(
                Table::Memories,
                "{$here} ORDER BY happened_from DESC NULLS LAST, id DESC LIMIT " . MemoryView::HAPPENED_HERE,
                $within,
            ),
        );
        $count = $this->pdo->prepare("SELECT count(*)::text FROM memories WHERE {$here}");
        $count->execute($within);

        return new MemoryView(
            $found,
            $notes,
            $references,
            $aliases,
            $this->links($memory, $minds),
            $found->happenedIn === null ? null : $this->memory($found->happenedIn),
            $happenedHere,
            (int) (PostgresRows::fetched($count)[0]['count'] ?? 0),
        );
    }

    /**
     * @param non-empty-list<Mind> $minds
     * @return list<LinkedMemory> the links from it and to it, oldest first, each with its other end
     */
    private function links(MemoryRef $memory, array $minds): array
    {
        $of = [$memory->mind->value, $memory->id->asString()];
        $links = [];
        $rows = $this->rows->read(
            Table::Links,
            '(mind = ? AND from_id = ?::uuid) OR (to_mind = ? AND to_id = ?::uuid) ORDER BY made_at, id',
            [...$of, ...$of],
        );
        foreach ($rows as $row) {
            $link = PostgresRows::made(Link::fromRow($row));
            $outgoing = $link->from->equals($memory);
            $end = $outgoing ? $link->to : $link->from;
            $other = in_array($end->mind, $minds, true) ? $this->memory($end) : null;
            if ($other !== null) {
                $links[] = new LinkedMemory(
                    $link,
                    $outgoing,
                    $other->ref,
                    $other->kind,
                    $other->title,
                    $other->isDeleted(),
                );
            }
        }

        return $links;
    }

    private function memory(MemoryRef $ref): ?Memory
    {
        $rows = $this->rows->read(
            Table::Memories,
            'mind = ? AND id = ?::uuid',
            [$ref->mind->value, $ref->id->asString()],
        );

        return $rows === [] ? null : PostgresRows::made(Memory::fromRow($rows[0]));
    }
}
