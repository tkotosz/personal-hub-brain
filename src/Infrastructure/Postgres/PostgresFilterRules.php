<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\ChangeLog\Table;
use App\Domain\Intake\FilterRule;
use App\Domain\Intake\FilterRules;
use App\Domain\Memory\Id;
use App\Domain\Memory\Mind;

/**
 * The filter rules in PostgreSQL (migrations/007-filter-rules.sql). They are written by the memory
 * store as actions of the change log; this reads them, through PostgresRows, as the change log
 * keeps them.
 */
final readonly class PostgresFilterRules implements FilterRules
{
    public function __construct(private PostgresRows $rows)
    {
    }

    public function all(): array
    {
        return array_map(
            static fn (array $row): FilterRule => PostgresRows::made(FilterRule::fromRow($row)),
            $this->rows->read(Table::FilterRules, 'mind = ? ORDER BY made_at, id', [Mind::Owner->value]),
        );
    }

    public function byId(Id $id): ?FilterRule
    {
        $rows = $this->rows->read(Table::FilterRules, 'mind = ? AND id = ?::uuid', [
            Mind::Owner->value,
            $id->asString(),
        ]);

        return $rows === [] ? null : PostgresRows::made(FilterRule::fromRow($rows[0]));
    }
}
