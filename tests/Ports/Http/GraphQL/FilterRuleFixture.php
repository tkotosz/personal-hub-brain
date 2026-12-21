<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Domain\Intake\FilterRule;
use App\Domain\Memory\InvalidValue;
use LogicException;

/** A filter rule for the port tests to give the stand-ins. */
final class FilterRuleFixture
{
    public const string ID = '00000000-0000-7000-9000-000000000001';

    private function __construct()
    {
    }

    public static function mail(): FilterRule
    {
        $rule = FilterRule::fromRow([
            'mind' => 'owner',
            'id' => self::ID,
            'service' => 'mail',
            'kind' => 'mail',
            'sender' => '@Example.com',
            'subject' => 'Receipt',
            'keep' => true,
            'reason' => 'Receipts matter',
            'made_by' => 'claude',
            'made_at' => '2026-12-20T08:00:00Z',
        ]);

        return $rule instanceof InvalidValue ? throw new LogicException("{$rule->field} {$rule->problem}") : $rule;
    }

    /** @return array<string, mixed> the rule as GraphQL gives it */
    public static function shown(): array
    {
        return [
            'id' => self::ID,
            'service' => 'mail',
            'kind' => 'MAIL',
            'sender' => '@example.com',
            'subject' => 'Receipt',
            'keep' => true,
            'reason' => 'Receipts matter',
            'madeBy' => 'CLAUDE',
            'madeAt' => '2026-12-20T08:00:00.000Z',
        ];
    }
}
