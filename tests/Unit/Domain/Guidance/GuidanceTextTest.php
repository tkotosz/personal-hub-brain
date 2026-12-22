<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Guidance;

use App\Domain\Guidance\GuidanceText;
use App\Domain\Guidance\Role;
use App\Domain\Memory\InvalidValue;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What a memory that guides Claude says: its limits in each role, its digest, its copy read back. */
final class GuidanceTextTest extends TestCase
{
    /** @return iterable<string, array{array<string, string|null>, Role, non-empty-string|null}> */
    public static function texts(): iterable
    {
        $skill = ['applies_when' => 'making tea', 'text' => 'Warm the pot.'];
        yield 'a core memory by its name alone' => [[], Role::Core, null];
        yield 'a skill' => [$skill, Role::Skill, null];
        yield 'a skill that says no when' => [['text' => 'x'], Role::Skill, 'applies_when is needed'];
        yield 'a skill that says no how' => [['applies_when' => 'x'], Role::Skill, 'text is needed'];
        yield 'the longest name' => [['name' => str_repeat('é', 100)], Role::Core, null];
        yield 'a longer name' => [
            ['name' => str_repeat('é', 101)], Role::Core, 'name is longer than 100 characters',
        ];
        yield 'the longest when' => [['applies_when' => str_repeat('é', 1000)], Role::Core, null];
        yield 'a longer when' => [
            ['applies_when' => str_repeat('é', 1001)], Role::Core, 'applies_when is longer than 1000 characters',
        ];
        yield 'the longest why' => [['why' => str_repeat('é', 1000)], Role::Core, null];
        yield 'a longer why' => [
            ['why' => str_repeat('é', 1001)], Role::Core, 'why is longer than 1000 characters',
        ];
        yield 'the longest core text' => [['text' => str_repeat('é', 2000)], Role::Core, null];
        yield 'a longer core text' => [
            ['text' => str_repeat('é', 2001)], Role::Core, 'text is longer than 2000 characters',
        ];
        yield 'the longest skill' => [[...$skill, 'text' => str_repeat('é', 30_000)], Role::Skill, null];
        yield 'a longer skill' => [
            [...$skill, 'text' => str_repeat('é', 30_001)], Role::Skill, 'text is longer than 30000 characters',
        ];
    }

    /**
     * @param array<string, string|null> $with
     * @param non-empty-string|null $problem
     */
    #[DataProvider('texts')]
    public function testWhatItMustSayInARole(array $with, Role $role, ?string $problem): void
    {
        $refused = self::text($with)->problemAs($role);

        self::assertStringStartsWith($problem ?? 'none', $refused === null
            ? 'none'
            : "{$refused->field} {$refused->problem}");
    }

    public function testTheDigestNamesExactlyThisText(): void
    {
        $text = self::text(['applies_when' => 'a', 'why' => 'b', 'text' => 'c']);

        self::assertSame($text->digest(), self::text(['text' => 'c', 'why' => 'b', 'applies_when' => 'a'])->digest());
        foreach (['name', 'applies_when', 'why', 'text'] as $field) {
            $other = GuidanceText::fromRow([...$text->toRow(), $field => 'other']);
            self::assertInstanceOf(GuidanceText::class, $other);
            self::assertNotSame($text->digest(), $other->digest(), $field);
        }
    }

    public function testTheLengthCountsAllOfItInCharacters(): void
    {
        self::assertSame(11, self::text([
            'name' => 'té', 'applies_when' => 'aéa', 'why' => 'é', 'text' => 'ééééé',
        ])->length());
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function badCopies(): iterable
    {
        yield 'no name' => [[], 'name'];
        yield 'a when that is no text' => [['name' => 'x', 'applies_when' => 1], 'applies_when'];
        yield 'a why that is no text' => [['name' => 'x', 'why' => []], 'why'];
        yield 'a text that is no text' => [['name' => 'x', 'text' => true], 'text'];
    }

    /** @param array<string, mixed> $row */
    #[DataProvider('badCopies')]
    public function testACopyThatIsNotOneIsRefused(array $row, string $field): void
    {
        $text = GuidanceText::fromRow($row);

        self::assertInstanceOf(InvalidValue::class, $text);
        self::assertSame($field, $text->field);
    }

    /** @param array<string, string|null> $with */
    private static function text(array $with): GuidanceText
    {
        $text = GuidanceText::fromRow(['name' => 'tea', ...$with]);

        return $text instanceof GuidanceText ? $text : throw new LogicException("{$text->field} {$text->problem}");
    }
}
