<?php

declare(strict_types=1);

namespace App\Domain\Intake;

use RuntimeException;

/** The owner's filter rules. It can be down, as a database can: that throws. */
interface FilterRules
{
    /**
     * Every rule, the newest first: the first that applies to a candidate decides it.
     *
     * @return list<FilterRule>
     * @throws RuntimeException
     */
    public function all(): array;
}
