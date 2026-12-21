<?php

declare(strict_types=1);

namespace App\Application\RemoveFilterRule\Component;

use App\Application\RemoveFilterRule\Data\FilterRuleToRemove;
use App\Application\RemoveFilterRule\Data\RuleToTakeAway;
use App\Application\Shared\Error\NotFound;
use App\Domain\Intake\FilterRules;
use App\Domain\Memory\Id;
use App\Domain\Memory\InvalidValue;
use RuntimeException;

/** The rule an id names. */
final readonly class FindRule
{
    public function __construct(private FilterRules $rules)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(FilterRuleToRemove $remove): RuleToTakeAway|InvalidValue|NotFound
    {
        $id = Id::from($remove->id);
        if ($id instanceof InvalidValue) {
            return $id;
        }
        $rule = $this->rules->byId($id);

        return $rule === null ? new NotFound('filter rule', $remove->id) : new RuleToTakeAway($remove->by, $rule);
    }
}
