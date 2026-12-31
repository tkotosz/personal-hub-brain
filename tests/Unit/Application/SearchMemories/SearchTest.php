<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\SearchMemories;

use App\Application\SearchMemories\Component\Search;
use App\Application\SearchMemories\Data\SearchQuery;
use App\Application\SearchMemories\Data\SearchResults;
use App\Application\SearchMemories\ReadModel\QuestionMeaning;
use App\Application\SearchMemories\ReadModel\SearchBranch;
use App\Application\SearchMemories\ReadModel\SearchFilters;
use App\Application\SearchMemories\ReadModel\SearchHit;
use App\Domain\Meaning\TextRole;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\Mind;
use App\Tests\Support\TestEmbedder;
use App\Tests\Support\TestRows;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

final class SearchTest extends TestCase
{
    public function testTheQueryIsReadIntoFilters(): void
    {
        $query = new SearchQuery(
            Maker::Claude,
            'Vízóra',
            'topic',
            'all',
            '2026-03-01T00:00:00Z',
            '2026-04-01T00:00:00Z',
            true,
            5,
        );
        $meaning = $this->asked($query)?->meaning;

        self::assertEquals(new SearchFilters(
            'Vízóra',
            [Mind::Owner, Mind::Claude],
            Kind::Topic,
            new DateTimeImmutable('2026-03-01T00:00:00Z'),
            new DateTimeImmutable('2026-04-01T00:00:00Z'),
            true,
            5,
            $meaning,
        ), $this->asked($query));
        self::assertEquals(
            new SearchFilters('vízóra', [Mind::Claude], null, null, null, false, 50, $meaning),
            $this->asked(self::query(mind: 'claude', most: 50)),
        );
        self::assertSame([Mind::Owner], $this->asked(self::query(most: 1))?->minds);
    }

    public function testTwentyAreGivenUnlessAskedOtherwise(): void
    {
        self::assertSame(20, $this->asked(self::query(most: null))?->most);
    }

    public function testTheQuestionIsEmbeddedAsAQuestionAndNearVectorsAreFoundWithinTheDistance(): void
    {
        $embedder = new TestEmbedder();

        $asked = $this->asked(self::query(words: 'Vízóra'), $embedder);

        $question = $embedder->embed(TextRole::Question, ['Vízóra'])[0];
        self::assertEquals(new QuestionMeaning($question, Search::MAX_DISTANCE), $asked?->meaning);
    }

    public function testWithoutTheEmbedderTheSearchGoesOnByWordsAndSaysSo(): void
    {
        $embedder = new TestEmbedder();
        $embedder->down = true;
        $store = self::store([self::hit('Vízóra', [], '')], 1);

        $results = new Search($store, $embedder)(self::query());

        self::assertNull($store->asked?->meaning);
        self::assertInstanceOf(SearchResults::class, $results);
        self::assertTrue($results->meaningSkipped);
        self::assertCount(1, $results->cards);
    }

    public function testASearchWithTheEmbedderDoesNotSayItSkippedMeaning(): void
    {
        $results = $this->search(self::query(), [self::hit('Vízóra', [], '')], 1);

        self::assertInstanceOf(SearchResults::class, $results);
        self::assertFalse($results->meaningSkipped);
    }

    public function testACardSaysWhichBranchesFoundIt(): void
    {
        $results = $this->search(self::query(words: 'bike ride'), [
            self::hit('Esti kör', [], '', foundBy: [SearchBranch::Meaning]),
            self::hit('Bike ride', [], '', foundBy: [SearchBranch::Spelling, SearchBranch::Meaning]),
            self::hit('Elsewhere', [], '', foundBy: [SearchBranch::Spelling]),
        ], 3);

        self::assertInstanceOf(SearchResults::class, $results);
        self::assertSame([['its meaning'], ['title'], ['a near spelling']], array_map(
            static fn ($card): array => $card->matchedIn,
            $results->cards,
        ));
        self::assertSame(
            [SearchBranch::Spelling, SearchBranch::Meaning],
            $results->cards[1]->foundBy,
        );
    }

    /** @return iterable<string, array{SearchQuery, InvalidValue}> */
    public static function refused(): iterable
    {
        yield 'no words' => [self::query(words: ' ,! '), new InvalidValue('words', 'are empty: say what to look for')];
        yield 'no such kind' => [
            self::query(kind: 'recipe'),
            new InvalidValue(
                'kind',
                '"recipe" is not a kind: note, place, context, topic, activity, mail, person, contract, '
                    . 'organization, coupon, bookmark',
            ),
        ];
        yield 'no such mind' => [
            self::query(mind: 'mine'),
            new InvalidValue('mind', '"mine" is not owner, claude, chatgpt, gemini, muse or all'),
        ];
        yield 'a start that is no moment' => [
            self::query(from: 'soon-ish moment'),
            new InvalidValue(
                'happened_from',
                '"soon-ish moment" is not a date and time in ISO 8601: 2026-12-20T10:00:00+01:00 '
                . '(with its offset, or Z for UTC), or a day alone: 2026-12-20',
            ),
        ];
        yield 'an end that is no moment' => [
            self::query(to: 'soon-ish moment'),
            new InvalidValue(
                'happened_to',
                '"soon-ish moment" is not a date and time in ISO 8601: 2026-12-20T10:00:00+01:00 '
                . '(with its offset, or Z for UTC), or a day alone: 2026-12-20',
            ),
        ];
        yield 'none at most' => [self::query(most: 0), new InvalidValue('most', 'is not 1 to 50')];
        yield 'too many' => [self::query(most: 51), new InvalidValue('most', 'is not 1 to 50')];
    }

    #[DataProvider('refused')]
    public function testAQueryThatCantBeIsRefusedAndNothingIsSearched(SearchQuery $query, InvalidValue $refusal): void
    {
        $store = self::store([], 0);

        self::assertEquals($refusal, new Search($store, new TestEmbedder())($query));
        self::assertNull($store->asked);
    }

    public function testEachCardSaysWhereTheWordsMatched(): void
    {
        $results = $this->search(self::query(words: 'Balaton futni'), [
            self::hit('Balaton kör', [], ''),
            self::hit('Afternoon ride', ['Zebra', 'the Balaton loop'], ''),
            self::hit('Weekend', [], "first line\nfutás a parton"),
            self::hit('Mail', [], '', 'a futás is in the evidence'),
            self::hit('Elsewhere', ['nothing'], 'nothing'),
        ], 9);

        self::assertInstanceOf(SearchResults::class, $results);
        self::assertSame(9, $results->total);
        self::assertSame(
            [['title'], ['alias "the Balaton loop"'], ['a note'], ['its evidence'], ['a near spelling']],
            array_map(static fn ($card): array => $card->matchedIn, $results->cards),
        );
        self::assertSame('Afternoon ride', $results->cards[1]->title);
        self::assertSame(Kind::Note, $results->cards[1]->kind);
        self::assertTrue($results->cards[1]->deleted);
        self::assertEquals(new DateTimeImmutable('2026-12-19T08:00:00Z'), $results->cards[1]->happenedFrom);
        self::assertEquals(new DateTimeImmutable('2026-12-19T09:00:00Z'), $results->cards[1]->happenedTo);
    }

    public function testACardSaysEveryPlaceTheWordsAre(): void
    {
        $results = $this->search(self::query(words: 'balaton'), [
            self::hit('Balaton kör', ['the Balaton loop'], 'Balaton again', 'Balaton mail'),
        ], 1);

        self::assertInstanceOf(SearchResults::class, $results);
        self::assertSame(
            ['title', 'alias "the Balaton loop"', 'a note', 'its evidence'],
            $results->cards[0]->matchedIn,
        );
    }

    /** @return iterable<string, array{string, string, list<string>}> */
    public static function stems(): iterable
    {
        yield 'a word without its last two letters' => ['vízórát', 'Vízóra leolvasás', ['title']];
        yield 'inside a longer word' => ['szerviz', 'Kerékpárszerviz', ['title']];
        yield 'three letters at least' => ['kör', 'Kórház', ['title']];
        yield 'not fewer than the stem' => ['kerékpárszerviz', 'Kerékpár', ['a near spelling']];
        yield 'not three letters of a four-letter word' => ['fuss', 'Futás', ['a near spelling']];
        yield 'not three letters short of the word' => ['futások', 'Futam', ['a near spelling']];
        yield 'letters, not bytes, in another script' => ['москва', 'Москве', ['title']];
        yield 'the stem in letters, not bytes' => ['москва', 'Море', ['a near spelling']];
    }

    /** @param list<string> $matchedIn */
    #[DataProvider('stems')]
    public function testAWordsStemIsLookedForAnywhere(string $words, string $title, array $matchedIn): void
    {
        $results = $this->search(self::query(words: $words), [self::hit($title, [], '')], 1);

        self::assertInstanceOf(SearchResults::class, $results);
        self::assertSame($matchedIn, $results->cards[0]->matchedIn);
    }

    /** @param list<SearchHit> $hits */
    private function search(SearchQuery $query, array $hits = [], int $total = 0): SearchResults|InvalidValue
    {
        return new Search(self::store($hits, $total), new TestEmbedder())($query);
    }

    /** The filters the search was asked with; none when the query was refused. */
    private function asked(SearchQuery $query, ?TestEmbedder $embedder = null): ?SearchFilters
    {
        $store = self::store([], 0);
        new Search($store, $embedder ?? new TestEmbedder())($query);

        return $store->asked;
    }

    /** @param list<SearchHit> $hits */
    private static function store(array $hits, int $total): RecordingSearch
    {
        return new RecordingSearch($hits, $total);
    }

    private static function query(
        string $words = 'vízóra',
        ?string $kind = null,
        string $mind = 'owner',
        ?string $from = null,
        ?string $to = null,
        ?int $most = 20,
        Maker $reader = Maker::Owner,
    ): SearchQuery {
        return new SearchQuery($reader, $words, $kind, $mind, $from, $to, false, $most);
    }

    /**
     * @param list<string> $aliases
     * @param non-empty-list<SearchBranch> $foundBy
     */
    private static function hit(
        string $title,
        array $aliases,
        string $notes,
        string $evidence = '',
        array $foundBy = [SearchBranch::Spelling],
    ): SearchHit {
        return new SearchHit(
            new MemoryRef(Mind::Owner, TestRows::id('00000000-0000-7000-8000-000000000001')),
            Kind::Note,
            $title,
            $aliases,
            $notes,
            $evidence,
            new DateTimeImmutable('2026-12-19T08:00:00Z'),
            new DateTimeImmutable('2026-12-19T09:00:00Z'),
            true,
            $foundBy,
        );
    }
}
