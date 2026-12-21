<?php

declare(strict_types=1);

namespace App\Infrastructure\Memory;

use App\Domain\ChangeLog\Table;
use App\Domain\Intake\FilterRule;
use App\Domain\Intake\FilterRules;
use App\Domain\Memory\Id;
use App\Domain\Memory\InvalidValue;
use RuntimeException;

/**
 * Filter rules in memory, for the tests: the rows the in-memory memory store keeps for them (they
 * are recorded as actions of it, as in PostgreSQL), read as rules.
 */
final readonly class InMemoryFilterRules implements FilterRules
{
    public function __construct(private InMemoryMemoryStore $store)
    {
    }

    public function all(): array
    {
        $rules = array_map(self::made(...), $this->store->table(Table::FilterRules));
        usort($rules, static fn (FilterRule $a, FilterRule $b): int => $a->madeAt <=> $b->madeAt
            ?: strcmp($a->id->asString(), $b->id->asString()));

        return $rules;
    }

    public function byId(Id $id): ?FilterRule
    {
        foreach ($this->all() as $rule) {
            if ($rule->id->equals($id)) {
                return $rule;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $row
     * @throws RuntimeException the row is not a rule
     */
    private static function made(array $row): FilterRule
    {
        $rule = FilterRule::fromRow($row);

        return $rule instanceof InvalidValue
            ? throw new RuntimeException("A row kept in memory is not valid: {$rule->field} {$rule->problem}")
            : $rule;
    }
}
