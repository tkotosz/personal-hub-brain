<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Domain\Intake\FilterRule;

/** A filter rule as GraphQL's `BrainFilterRule`. */
final class FilterRuleShapes
{
    private function __construct()
    {
    }

    /** @return array<string, mixed> */
    public static function of(FilterRule $rule): array
    {
        return [
            'id' => $rule->id->asString(),
            'service' => $rule->service,
            'kind' => strtoupper($rule->kind->value),
            'sender' => $rule->sender?->asString(),
            'subject' => $rule->subject,
            'keep' => $rule->keep,
            'reason' => $rule->reason,
            'madeBy' => strtoupper($rule->madeBy->value),
            'madeAt' => Shapes::time($rule->madeAt),
        ];
    }
}
