<?php

declare(strict_types=1);

namespace App\Application\AddFilterRule;

use App\Application\AddFilterRule\Component\MakeRule;
use App\Application\AddFilterRule\Component\RecordRule;
use App\Application\AddFilterRule\Component\SettleHeld;
use App\Application\AddFilterRule\Data\FilterRuleToAdd;
use App\Application\Shared\Data\FilterRuleChanged;
use App\Application\Shared\Error\RuleExists;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * A filter rule is added as one action (undoing it takes the rule away); the held proposals of its
 * service that the rules now decide are decided and carried out.
 */
final readonly class AddFilterRule
{
    /** @return Pipeline<FilterRuleToAdd, FilterRuleChanged, InvalidValue|RuleExists|ChangedMeanwhile|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(FilterRuleToAdd::class, 'Add a filter rule')
            ->pipe(MakeRule::class)
            ->pipe(RecordRule::class)
            ->pipe(SettleHeld::class);
    }
}
