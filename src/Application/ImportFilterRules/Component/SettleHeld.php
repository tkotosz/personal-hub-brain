<?php

declare(strict_types=1);

namespace App\Application\ImportFilterRules\Component;

use App\Application\ImportFilterRules\Data\FilterRulesImported;
use App\Application\ImportFilterRules\Data\RulesRecorded;
use App\Application\Intake\Intake;
use App\Domain\Intake\FilterRule;
use RuntimeException;

/**
 * The held candidates of the services the rules are for classified again, as when one rule is
 * added: those the rules now decide are carried out, the rest stay held.
 */
final readonly class SettleHeld
{
    public function __construct(private Intake $intake)
    {
    }

    /** @throws RuntimeException a store is down */
    public function __invoke(RulesRecorded $recorded): FilterRulesImported
    {
        $settled = 0;
        if ($recorded->action !== null) {
            $services = array_unique(array_map(
                static fn (FilterRule $rule): string => $rule->service,
                $recorded->rules,
            ));
            foreach ($services as $service) {
                $run = $this->intake->settleHeld($service, Intake::SETTLE_PAGE);
                $settled += $run->in - $run->failed();
            }
        }

        return new FilterRulesImported(count($recorded->rules), $recorded->action, $settled);
    }
}
