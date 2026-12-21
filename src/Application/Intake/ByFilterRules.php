<?php

declare(strict_types=1);

namespace App\Application\Intake;

use App\Domain\Intake\Candidate;
use App\Domain\Intake\Decision;
use App\Domain\Intake\FilterRules;
use RuntimeException;

/** The owner's filter rules: the first that applies (the newest first) keeps or forgets, with its reason. */
final readonly class ByFilterRules implements Classifier
{
    public function __construct(private FilterRules $rules)
    {
    }

    /** @throws RuntimeException */
    public function classify(Candidate $candidate): ?Decision
    {
        foreach ($this->rules->all() as $rule) {
            if ($rule->appliesTo($candidate)) {
                return $rule->keep ? Decision::keep([$rule->reason]) : Decision::forget([$rule->reason]);
            }
        }

        return null;
    }
}
