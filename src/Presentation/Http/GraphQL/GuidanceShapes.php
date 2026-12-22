<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\Shared\Data\ListedGuidance;
use App\Domain\Guidance\GuidanceText;

/** A memory that guides the agents as GraphQL's `BrainGuidance`. */
final class GuidanceShapes
{
    private function __construct()
    {
    }

    /** @return array<string, mixed> */
    public static function of(ListedGuidance $listed): array
    {
        $guidance = $listed->guidance;

        return [
            'memoryId' => $guidance->memory->asString(),
            'role' => strtoupper($guidance->role->value),
            'waits' => $listed->waits(),
            'current' => self::text($listed->current),
            'inForce' => $guidance->approved === null ? null : self::text($guidance->approved),
            'askedBy' => strtoupper($guidance->askedBy->value),
            'askedAt' => Shapes::time($guidance->askedAt),
            'approvedAt' => $guidance->approvedAt === null ? null : Shapes::time($guidance->approvedAt),
        ];
    }

    /** @return array<string, mixed> */
    private static function text(GuidanceText $text): array
    {
        return [
            'name' => $text->name,
            'appliesWhen' => $text->appliesWhen,
            'why' => $text->why,
            'text' => $text->text,
            'digest' => $text->digest(),
        ];
    }
}
