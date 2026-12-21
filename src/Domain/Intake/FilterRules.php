<?php

declare(strict_types=1);

namespace App\Domain\Intake;

use App\Domain\Memory\Id;
use RuntimeException;

/**
 * The owner's filter rules, kept in the change log: added and removed as actions of the memory
 * store (`Table::FilterRules`), read here. It can be down, as a database can: that throws.
 */
interface FilterRules
{
    /**
     * Every rule, the oldest first: of the rules that apply to a candidate, the narrowest decides
     * (FilterRule::narrowness), the oldest of equally narrow ones.
     *
     * @return list<FilterRule>
     * @throws RuntimeException
     */
    public function all(): array;

    /** @throws RuntimeException */
    public function byId(Id $id): ?FilterRule;
}
