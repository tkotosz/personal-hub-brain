<?php

declare(strict_types=1);

namespace App\Domain\Intake;

use RuntimeException;

/** The owner's filter rules. It can be down, as a database can: that throws. */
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
}
