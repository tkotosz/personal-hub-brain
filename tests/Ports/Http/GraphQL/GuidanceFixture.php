<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\Shared\Data\ListedGuidance;
use App\Domain\Guidance\Guidance;
use App\Domain\Guidance\GuidanceText;
use LogicException;

/** A skill with one text in force and another waiting, and how the API shows it. */
final class GuidanceFixture
{
    public const string ID = 'claude/00000000-0000-7000-8000-000000000001';
    public const string FIELDS = '{ memoryId role waits current { name appliesWhen why text digest }'
        . ' inForce { name appliesWhen why text digest } askedBy askedAt approvedAt }';

    public static function skill(): ListedGuidance
    {
        $guidance = Guidance::fromRow([
            'mind' => 'claude',
            'memory_id' => substr(self::ID, strlen('claude/')),
            'role' => 'skill',
            'asked_by' => 'claude',
            'asked_at' => '2026-12-20T10:00:00+00:00',
            'approved' => self::text('Warm the pot.')->toRow(),
            'approved_at' => '2026-12-20T11:00:00+00:00',
        ]);

        return $guidance instanceof Guidance
            ? new ListedGuidance($guidance, self::text('Use cold water.'))
            : throw new LogicException("{$guidance->field} {$guidance->problem}");
    }

    /** @return array<string, mixed> */
    public static function shown(): array
    {
        return [
            'memoryId' => self::ID,
            'role' => 'SKILL',
            'waits' => true,
            'current' => self::shownText('Use cold water.'),
            'inForce' => self::shownText('Warm the pot.'),
            'askedBy' => 'CLAUDE',
            'askedAt' => '2026-12-20T10:00:00.000Z',
            'approvedAt' => '2026-12-20T11:00:00.000Z',
        ];
    }

    /** @return array<string, mixed> */
    private static function shownText(string $text): array
    {
        return [
            'name' => 'tea',
            'appliesWhen' => 'making tea',
            'why' => 'guests',
            'text' => $text,
            'digest' => self::text($text)->digest(),
        ];
    }

    private static function text(string $text): GuidanceText
    {
        $made = GuidanceText::fromRow([
            'name' => 'tea',
            'applies_when' => 'making tea',
            'why' => 'guests',
            'text' => $text,
        ]);

        return $made instanceof GuidanceText ? $made : throw new LogicException('no text');
    }
}
