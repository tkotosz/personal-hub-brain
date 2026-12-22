<?php

declare(strict_types=1);

namespace App\Application\AddFilterRule\Component;

use App\Application\AddFilterRule\Data\RuleRecorded;
use App\Application\Intake\Intake;
use App\Application\Shared\Data\FilterRuleChanged;
use RuntimeException;

/**
 * The held candidates of the rule's service classified again: those the rules now decide are
 * carried out (each as an action of its own, by the intake), the rest stay held.
 */
final readonly class SettleHeld
{
    public function __construct(private Intake $intake)
    {
    }

    /** @throws RuntimeException a store is down */
    public function __invoke(RuleRecorded $recorded): FilterRuleChanged
    {
        $run = $this->intake->settleHeld($recorded->rule->service, Intake::SETTLE_PAGE);

        return new FilterRuleChanged($recorded->rule, $recorded->action, $run->in - $run->failed());
    }
}
