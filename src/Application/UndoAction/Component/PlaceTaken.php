<?php

declare(strict_types=1);

namespace App\Application\UndoAction\Component;

use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\RowKey;
use App\Domain\ChangeLog\Table;
use App\Domain\Intake\FilterRule;
use App\Domain\Intake\FilterRules;
use App\Domain\Memory\Alias;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Link;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Reference;
use RuntimeException;

/**
 * The rows that now stand where a change would put one back, of what is kept only once: the
 * reference with the same address, the memory's alias of the same name, the same link (a mutual one
 * either way round), the filter rule for the same service, kind, sender and subject.
 */
final readonly class PlaceTaken
{
    public function __construct(private MemoryStore $store, private FilterRules $rules)
    {
    }

    /**
     * @return list<RowKey> never the change's own row; none for a change that puts nothing back
     * @throws RuntimeException the store is down
     */
    public function by(RowChange $change): array
    {
        $row = $change->after;
        if ($row === null) {
            return [];
        }
        $there = match ($change->key->table) {
            Table::Memories, Table::Notes => [],
            Table::References => $this->references(self::made(Reference::fromRow($row))),
            Table::Aliases => $this->aliases(self::made(Alias::fromRow($row))),
            Table::Links => $this->links(self::made(Link::fromRow($row))),
            Table::FilterRules => $this->rules(self::made(FilterRule::fromRow($row))),
        };

        return array_values(array_filter($there, static fn (RowKey $key): bool => !$key->equals($change->key)));
    }

    /** @return list<RowKey> */
    private function references(Reference $back): array
    {
        $there = $this->store->referenceIn($back->mind, $back->address);

        return $there === null ? [] : [new RowKey(Table::References, $there->mind, $there->id)];
    }

    /** @return list<RowKey> */
    private function aliases(Alias $back): array
    {
        $there = [];
        foreach ($this->store->aliasesOf($back->memory()) as $alias) {
            if ($alias->isNamed($back->name)) {
                $there[] = new RowKey(Table::Aliases, $alias->mind, $alias->id);
            }
        }

        return $there;
    }

    /** @return list<RowKey> */
    private function links(Link $back): array
    {
        $there = [];
        $ways = [[$back->from, $back->to]];
        if ($back->type->isMutual()) {
            $ways[] = [$back->to, $back->from];
        }
        foreach ($ways as [$from, $to]) {
            $link = $this->store->linkBetween($from, $to, $back->type);
            if ($link !== null) {
                $there[] = new RowKey(Table::Links, $link->mind, $link->id);
            }
        }

        return $there;
    }

    /** @return list<RowKey> */
    private function rules(FilterRule $back): array
    {
        $there = [];
        foreach ($this->rules->all() as $rule) {
            if ($rule->isSameAs($back)) {
                $there[] = RowKey::of(Table::FilterRules, $rule->toRow());
            }
        }

        return $there;
    }

    /**
     * @template T of Reference|Alias|Link|FilterRule
     * @param T|InvalidValue $row
     * @return T
     * @throws RuntimeException the change log holds a row that isn't one
     */
    private static function made(Reference|Alias|Link|FilterRule|InvalidValue $row): Reference|Alias|Link|FilterRule
    {
        return $row instanceof InvalidValue
            ? throw new RuntimeException("A row of the change log is not valid: {$row->field} {$row->problem}")
            : $row;
    }
}
