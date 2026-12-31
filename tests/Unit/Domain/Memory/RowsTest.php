<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Memory;

use App\Domain\Memory\Alias;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Link;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\Mind;
use App\Domain\Memory\Note;
use App\Domain\Memory\Reference;
use App\Domain\Memory\Row;
use App\Tests\Support\TestRows;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Memories, notes, references and aliases made from rows: every column checked as it is read. */
final class RowsTest extends TestCase
{
    private const string ID = '00000000-0000-7000-8000-000000000001';

    /** @return iterable<string, array{array<string, mixed>, InvalidValue}> */
    public static function memoriesThatCantBe(): iterable
    {
        yield 'an unknown kind' => [
            ['kind' => 'recipe'],
            new InvalidValue(
                'kind',
                '"recipe" is not a kind: note, place, context, topic, activity, mail, person, contract, '
                    . 'organization, coupon, bookmark',
            ),
        ];
        yield 'an empty title' => [['title' => '   '], new InvalidValue('title', 'is empty')];
        yield 'a title too long' => [
            ['title' => str_repeat('é', 501)],
            new InvalidValue('title', 'is longer than 500 characters'),
        ];
        yield 'no origin' => [['origin' => null], new InvalidValue('origin', 'is missing')];
        yield 'a start only' => [
            ['happened_to' => null],
            new InvalidValue('happened_to', 'is empty while happened_from is set: give both, or one moment'),
        ];
        yield 'an end only' => [
            ['happened_from' => null],
            new InvalidValue('happened_from', 'is empty while happened_to is set: give both, or one moment'),
        ];
        yield 'a mind for a place only' => [
            ['happened_in_mind' => 'owner'],
            new InvalidValue('happened_in_id', 'is missing'),
        ];
        yield 'an id for a place only' => [
            ['happened_in_id' => self::ID],
            new InvalidValue('happened_in_mind', 'is not a mind: owner, claude, chatgpt, gemini or muse'),
        ];
        yield 'properties that are a list' => [
            ['properties' => [1, 2]],
            new InvalidValue('properties', 'is not a JSON object'),
        ];
        yield 'a why that is no text' => [['why' => 3], new InvalidValue('why', 'is not text')];
        yield 'an unknown maker' => [
            ['made_by' => 'someone'],
            new InvalidValue('made_by', 'is not a maker: owner, claude, chatgpt, gemini, muse, automations or system'),
        ];
        yield 'no moment' => [
            ['recorded_at' => 'yesterday-ish'],
            new InvalidValue('recorded_at', 'is not a date and time'),
        ];
    }

    /** @param array<string, mixed> $with */
    #[DataProvider('memoriesThatCantBe')]
    public function testAMemoryThatCantBeIsRefused(array $with, InvalidValue $refusal): void
    {
        self::assertEquals($refusal, Memory::fromRow(TestRows::memory(TestRows::id(self::ID), Mind::Owner, $with)));
    }

    public function testAMemoryWithoutShapesHasNone(): void
    {
        $memory = Memory::fromRow(TestRows::memory(TestRows::id(self::ID), Mind::Owner, [
            'happened_shape' => null,
            'recorded_shape' => null,
        ]));

        self::assertInstanceOf(Memory::class, $memory);
        self::assertNull($memory->toRow()['happened_shape']);
        self::assertNull($memory->toRow()['recorded_shape']);
    }

    public function testAMemorysTextIsTrimmedAndEmptyTextIsNone(): void
    {
        $memory = Memory::fromRow(TestRows::memory(TestRows::id(self::ID), Mind::Owner, [
            'title' => '  Water meter  ',
            'why' => '  it was wrong  ',
            'applies_when' => '   ',
        ]));

        self::assertInstanceOf(Memory::class, $memory);
        self::assertSame('Water meter', $memory->title);
        self::assertSame('it was wrong', $memory->why);
        self::assertNull($memory->appliesWhen);
        self::assertInstanceOf(Memory::class, Memory::fromRow(TestRows::memory(TestRows::id(self::ID), Mind::Owner, [
            'title' => str_repeat('é', 500),
        ])));
    }

    public function testAMemoryPointsAtItsOriginAndWhereItHappenedAndWasRecorded(): void
    {
        $place = new MemoryRef(Mind::Owner, TestRows::id('00000000-0000-7000-8000-000000000002'));
        $friend = new MemoryRef(Mind::Owner, TestRows::id('00000000-0000-7000-8000-000000000003'));
        $phone = new MemoryRef(Mind::Owner, TestRows::id('00000000-0000-7000-8000-000000000004'));
        $memory = Memory::fromRow(TestRows::memory(TestRows::id(self::ID), Mind::Owner, [
            ...Row::memoryColumns('origin', $friend),
            ...Row::memoryColumns('happened_in', $place),
            ...Row::memoryColumns('recorded_in', $phone),
        ]));

        self::assertInstanceOf(Memory::class, $memory);
        self::assertTrue($memory->pointsAt($friend));
        self::assertTrue($memory->pointsAt($place));
        self::assertTrue($memory->pointsAt($phone));
        self::assertFalse($memory->pointsAt(new MemoryRef(Mind::Claude, $place->id)));
    }

    public function testANoteHasText(): void
    {
        $memory = new MemoryRef(Mind::Owner, TestRows::id(self::ID));

        self::assertSame(
            'a note',
            Note::fromRow(TestRows::note(TestRows::id(self::ID), $memory, ['text' => ' a note ']))->text ?? null,
        );
        self::assertEquals(
            new InvalidValue('text', 'is empty'),
            Note::fromRow(TestRows::note(TestRows::id(self::ID), $memory, ['text' => ' '])),
        );
        self::assertEquals(
            new InvalidValue('text', 'is empty'),
            Note::fromRow(TestRows::note(TestRows::id(self::ID), $memory, ['text' => 5])),
        );
    }

    public function testALinkOfATypeThereIsNotIsRefusedListingTheTypes(): void
    {
        $from = new MemoryRef(Mind::Owner, TestRows::id(self::ID));
        $to = new MemoryRef(Mind::Owner, TestRows::id('00000000-0000-7000-8000-000000000002'));

        self::assertEquals(
            new InvalidValue(
                'type',
                '"loves" is not a link type: related, part_of, replaced_by, came_from, about, merged_into, with',
            ),
            Link::fromRow(TestRows::link(TestRows::id('00000000-0000-7000-8000-000000000003'), $from, $to, [
                'type' => 'loves',
            ])),
        );
    }

    public function testAnAliasIsANameOfAtMost200Characters(): void
    {
        $memory = new MemoryRef(Mind::Owner, TestRows::id(self::ID));
        $alias = Alias::fromRow(TestRows::alias(TestRows::id(self::ID), $memory, ['alias' => ' The Loop ']));

        self::assertInstanceOf(Alias::class, $alias);
        self::assertSame('The Loop', $alias->name);
        self::assertTrue($alias->isNamed(' the loop'));
        self::assertFalse($alias->isNamed('the loops'));
        $accented = Alias::fromRow(TestRows::alias(TestRows::id(self::ID), $memory, ['alias' => 'Örs vezér tere']));
        self::assertInstanceOf(Alias::class, $accented);
        self::assertTrue($accented->isNamed('ÖRS VEZÉR TERE'));
        self::assertInstanceOf(
            Alias::class,
            Alias::fromRow(TestRows::alias(TestRows::id(self::ID), $memory, ['alias' => str_repeat('é', 200)])),
        );
        self::assertEquals(
            new InvalidValue('alias', 'is longer than 200 characters'),
            Alias::fromRow(TestRows::alias(TestRows::id(self::ID), $memory, ['alias' => str_repeat('é', 201)])),
        );
        self::assertEquals(
            new InvalidValue('alias', 'is empty'),
            Alias::fromRow(TestRows::alias(TestRows::id(self::ID), $memory, ['alias' => null])),
        );
    }

    /** @return iterable<string, array{mixed, string|null}> */
    public static function addresses(): iterable
    {
        yield 'a hub record' => ['hub://activities/123', 'hub://activities/123'];
        yield 'spaces around it trimmed' => [' https://example.com/a ', 'https://example.com/a'];
        yield 'a scheme of letters, digits, +, - and .' => ['a1+b-c.d:x', 'a1+b-c.d:x'];
        yield 'one character after the colon' => ['x:y', 'x:y'];
        yield 'no scheme' => ['activity/123', null];
        yield 'a colon first' => [':123', null];
        yield 'a scheme starting with a digit' => ['1x:y', null];
        yield 'a scheme with other characters' => ['ga_rmin://x', null];
        yield 'nothing after the colon' => ['hub:', null];
        yield 'a space inside' => ['hub://activities 123', null];
        yield 'not text' => [123, null];
    }

    #[DataProvider('addresses')]
    public function testAReferencesAddressHasASchemeAndNoSpaces(mixed $address, ?string $kept): void
    {
        $reference = Reference::fromRow(TestRows::reference(
            TestRows::id(self::ID),
            new MemoryRef(Mind::Owner, TestRows::id(self::ID)),
            ['address' => $address],
        ));

        self::assertEquals(
            $kept ?? new InvalidValue('address', 'is not an address: scheme:rest, as hub://activities/123'),
            $reference instanceof Reference ? $reference->address : $reference,
        );
    }

    public function testAReferenceIsOfTheHubServiceItsAddressNames(): void
    {
        $of = static function (string $address): Reference {
            $reference = Reference::fromRow(TestRows::reference(
                TestRows::id(self::ID),
                new MemoryRef(Mind::Owner, TestRows::id(self::ID)),
                ['address' => $address],
            ));

            return $reference instanceof Reference ? $reference : self::fail('not a reference');
        };

        self::assertTrue($of('hub://activities/123')->isOf('activities'));
        self::assertTrue($of('hub://mail/message/abc')->isOf('mail'));
        self::assertFalse($of('hub://activities/123')->isOf('mail'));
        self::assertFalse($of('hub://activitiesx/123')->isOf('activities'));
        self::assertFalse($of('https://activities/123')->isOf('activities'));
    }
}
