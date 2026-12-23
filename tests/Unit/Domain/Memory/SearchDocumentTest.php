<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Memory;

use App\Domain\Memory\Alias;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\Mind;
use App\Domain\Memory\Note;
use App\Domain\Memory\Reference;
use App\Domain\Memory\SearchDocument;
use App\Tests\Support\TestRows;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The edges of a search document: what it cuts, leaves out and never holds. */
final class SearchDocumentTest extends TestCase
{
    private const string ID = '00000000-0000-7000-8000-000000000001';

    public function testItHoldsTheTitleTheTextTheKindsAndAliasesTheDayAndTheLink(): void
    {
        $memory = self::memory(['kind' => 'topic']);

        $document = SearchDocument::of(
            $memory,
            [self::note('First'), self::note('Second')],
            [self::alias('the loop')],
            [],
        );

        self::assertSame('owner/' . self::ID, $document->id);
        self::assertSame([
            'type' => 'memory',
            'id' => 'owner/' . self::ID,
            'title' => 'Vízóra leolvasás, Örs vezér tere',
            'text' => "First\n\nSecond",
            'link' => '/brain/memories/owner/' . self::ID,
            'date' => '2026-06-01T08:00:00.000Z',
            'keywords' => ['topic', 'the loop'],
            'described' => true,
        ], $document->data);
    }

    public function testNothingElseOfTheMemoryIsInIt(): void
    {
        $document = SearchDocument::of(self::memory(['evidence' => 'raw mail text']), [], [], []);

        self::assertStringNotContainsString('raw mail text', serialize($document->data));
        self::assertStringNotContainsString('meter', serialize($document->data), 'properties are left out');
        self::assertSame(['type', 'id', 'title', 'link', 'date', 'keywords', 'described'], array_keys($document->data));
    }

    public function testTextAndDateAreLeftOutWhenThereAreNone(): void
    {
        $document = SearchDocument::of(self::memory(['happened_from' => null, 'happened_to' => null]), [], [], []);

        self::assertSame(['type', 'id', 'title', 'link', 'keywords', 'described'], array_keys($document->data));
    }

    public function testTheDayIsInUtcWithMilliseconds(): void
    {
        $document = SearchDocument::of(self::memory([
            'happened_from' => '2026-06-01T10:15:30.123456+00:00',
            'happened_to' => '2026-06-01T11:00:00.000000+00:00',
        ]), [], [], []);

        self::assertSame('2026-06-01T10:15:30.123Z', $document->data['date']);
    }

    public function testTheTitleIsCutTo300Characters(): void
    {
        $document = SearchDocument::of(self::memory(['title' => str_repeat('á', 400)]), [], [], []);

        self::assertSame(str_repeat('á', 300), $document->data['title']);
        self::assertSame(
            str_repeat('b', 300),
            SearchDocument::of(self::memory(['title' => str_repeat('b', 300)]), [], [], [])->data['title'],
        );
    }

    public function testTheTextIsCutTo20000CharactersAcrossNotes(): void
    {
        $document = SearchDocument::of(
            self::memory(),
            [self::note(str_repeat('ő', 19998)), self::note('abcdef')],
            [],
            [],
        );

        $text = $document->data['text'];
        self::assertIsString($text);
        self::assertSame(str_repeat('ő', 19998) . "\n\n", $text);
        self::assertSame(20000, mb_strlen($text));
    }

    public function testAtMost50KeywordsEachCutTo100Characters(): void
    {
        $aliases = array_map(static fn (int $n): Alias => self::alias("alias {$n}"), range(1, 60));
        $aliases[] = self::alias(str_repeat('x', 150));

        $keywords = SearchDocument::of(self::memory(), [], $aliases, [])->data['keywords'];

        self::assertIsArray($keywords);
        self::assertCount(50, $keywords);
        self::assertSame('note', $keywords[0]);
        self::assertSame('alias 49', $keywords[49]);
        $long = SearchDocument::of(self::memory(), [], [self::alias(str_repeat('x', 150))], [])->data['keywords'];
        self::assertIsArray($long);
        self::assertSame(str_repeat('x', 100), $long[1]);
    }

    public function testOnlyActivitiesAndPlacesAreNotDescribed(): void
    {
        $not = array_values(array_filter(Kind::cases(), static function (Kind $kind): bool {
            $memory = self::memory(['kind' => $kind->value, 'properties' => ['sport' => 'ride']]);

            return !array_key_exists('described', SearchDocument::of($memory, [], [], [])->data);
        }));

        self::assertSame([Kind::Place, Kind::Activity], $not);
    }

    /**
     * @param list<Reference> $references
     * @param array<string, string>|null $about
     */
    #[DataProvider('references')]
    public function testItIsAboutTheOneHubRecordItRefersTo(array $references, ?array $about): void
    {
        self::assertSame($about, SearchDocument::of(self::memory(), [], [], $references)->data['about'] ?? null);
    }

    /** @return iterable<string, array{list<Reference>, array<string, string>|null}> */
    public static function references(): iterable
    {
        $ride = self::reference('hub://activities/ride-1');
        yield 'a record' => [[$ride], ['service' => 'activities', 'id' => 'ride-1']];
        yield 'a record with its type' => [
            [self::reference('hub://bills/statement/s-1')],
            ['service' => 'bills', 'id' => 's-1'],
        ];
        yield 'a record, its file and a web page' => [
            [self::reference('hub://files/f-1'), $ride, self::reference('https://example.com/ride')],
            ['service' => 'activities', 'id' => 'ride-1'],
        ];
        yield 'a file' => [[self::reference('hub://files/f-1')], null];
        yield 'a record that is gone' => [
            [self::reference('hub://activities/ride-1', ['gone_at' => '2026-06-02T08:00:00.000000+00:00'])],
            null,
        ];
        yield 'two records' => [[$ride, self::reference('hub://activities/ride-2')], null];
        yield 'an address without an id' => [[self::reference('hub://activities/')], null];
        yield 'an address without a service' => [[self::reference('hub:///ride-1')], null];
        yield 'only a service' => [[self::reference('hub://activities')], null];
        yield 'nothing' => [[], null];
    }

    /** @param array<string, mixed> $with */
    private static function reference(string $address, array $with = []): Reference
    {
        $reference = Reference::fromRow(TestRows::reference(
            TestRows::id('00000000-0000-7000-8000-000000000004'),
            new MemoryRef(Mind::Owner, TestRows::id(self::ID)),
            ['address' => $address, ...$with],
        ));

        return $reference instanceof Reference
            ? $reference
            : throw new LogicException("{$reference->field} {$reference->problem}");
    }

    /** @param array<string, mixed> $with */
    private static function memory(array $with = []): Memory
    {
        $memory = Memory::fromRow(TestRows::memory(TestRows::id(self::ID), Mind::Owner, $with));

        return $memory instanceof Memory ? $memory : throw new LogicException("{$memory->field} {$memory->problem}");
    }

    private static function note(string $text): Note
    {
        $note = Note::fromRow(TestRows::note(
            TestRows::id('00000000-0000-7000-8000-000000000002'),
            new MemoryRef(Mind::Owner, TestRows::id(self::ID)),
            ['text' => $text],
        ));

        return $note instanceof Note ? $note : throw new LogicException("{$note->field} {$note->problem}");
    }

    private static function alias(string $name): Alias
    {
        $alias = Alias::fromRow(TestRows::alias(
            TestRows::id('00000000-0000-7000-8000-000000000003'),
            new MemoryRef(Mind::Owner, TestRows::id(self::ID)),
            ['alias' => $name],
        ));

        return $alias instanceof Alias ? $alias : throw new LogicException("{$alias->field} {$alias->problem}");
    }
}
