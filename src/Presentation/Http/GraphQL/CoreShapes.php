<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\Shared\Data\Core;
use App\Application\Shared\Data\CoreMemory;
use App\Domain\Voting\Vote;
use DateTimeImmutable;

/** The core as GraphQL's `BrainCore`. */
final class CoreShapes
{
    private function __construct()
    {
    }

    /** @return array<string, mixed> */
    public static function of(Core $core): array
    {
        $memory = static fn (CoreMemory $memory): array => self::memory($memory, $core->at);

        return [
            'memories' => array_map($memory, $core->memories),
            'next' => array_map($memory, $core->next),
            'length' => $core->length,
            'longest' => Core::LONGEST,
        ];
    }

    /** A score to two decimals: it changes with every second, and nobody reads more. */
    public static function points(float $points): float
    {
        return round($points, 2);
    }

    /** @return array<string, mixed> */
    private static function memory(CoreMemory $memory, DateTimeImmutable $now): array
    {
        return [
            'memoryId' => $memory->voted->memory->asString(),
            'kind' => strtoupper($memory->kind->value),
            'title' => $memory->text->title,
            'appliesWhen' => $memory->text->appliesWhen,
            'text' => $memory->text->text,
            'isCut' => $memory->text->isCut,
            'score' => self::points($memory->voted->score),
            'votes' => array_map(static fn (Vote $vote): array => self::vote($vote, $now), $memory->voted->votes),
        ];
    }

    /** @return array<string, mixed> */
    private static function vote(Vote $vote, DateTimeImmutable $now): array
    {
        return [
            'kind' => strtoupper($vote->kind->value),
            'points' => $vote->points,
            'countsNow' => self::points($vote->pointsAt($now)),
            'by' => strtoupper($vote->by->value),
            'reason' => $vote->reason,
            'at' => Shapes::time($vote->at),
        ];
    }
}
