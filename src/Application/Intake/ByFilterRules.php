<?php

declare(strict_types=1);

namespace App\Application\Intake;

use App\Domain\Intake\Candidate;
use App\Domain\Intake\Decision;
use App\Domain\Intake\FilterRule;
use App\Domain\Intake\FilterRules;
use RuntimeException;

/** The owner's filter rules: the narrowest that applies keeps or forgets, with its reason. */
final readonly class ByFilterRules implements Classifier
{
    public function __construct(private FilterRules $rules)
    {
    }

    /** @throws RuntimeException */
    public function classify(Candidate $candidate): ?Decision
    {
        // the narrowest rule that applies decides; of equally narrow ones, the oldest (all() lists
        // them oldest first, and the sort keeps that order)
        $applying = array_values(array_filter(
            $this->rules->all(),
            static fn (FilterRule $rule): bool => $rule->appliesTo($candidate),
        ));
        usort($applying, static fn (FilterRule $a, FilterRule $b): int => $b->narrowness() <=> $a->narrowness());
        $rule = $applying[0] ?? null;
        if ($rule === null) {
            return null;
        }

        return $rule->keep ? Decision::keep([$rule->reason]) : Decision::forget([$rule->reason]);
    }
}
