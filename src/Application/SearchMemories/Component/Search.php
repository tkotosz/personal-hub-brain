<?php

declare(strict_types=1);

namespace App\Application\SearchMemories\Component;

use App\Application\SearchMemories\Data\SearchCard;
use App\Application\SearchMemories\Data\SearchQuery;
use App\Application\SearchMemories\Data\SearchResults;
use App\Application\SearchMemories\ReadModel\MemorySearch;
use App\Application\SearchMemories\ReadModel\SearchFilters;
use App\Application\SearchMemories\ReadModel\SearchHit;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Mind;
use App\Domain\Memory\Moment;
use App\Domain\Memory\Words;
use DateTimeImmutable;
use RuntimeException;

/**
 * The query checked, the search run, each hit made a card saying where the words are: the title,
 * an alias (named), a note, its evidence (a mail's text); "a near spelling" when only a word close
 * to one matched. 20 cards unless asked, 50 at most.
 */
final readonly class Search
{
    public const int USUAL = 20;
    public const int MOST = 50;

    public function __construct(private MemorySearch $search)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(SearchQuery $query): SearchResults|InvalidValue
    {
        $filters = self::filters($query);
        if ($filters instanceof InvalidValue) {
            return $filters;
        }
        $hits = $this->search->search($filters);
        $words = Words::of($query->words);

        return new SearchResults(
            array_map(static fn (SearchHit $hit): SearchCard => new SearchCard(
                $hit->memory,
                $hit->kind,
                $hit->title,
                $hit->happenedFrom,
                $hit->happenedTo,
                $hit->deleted,
                self::matchedIn($hit, $words),
            ), $hits->hits),
            $hits->total,
        );
    }

    private static function filters(SearchQuery $query): SearchFilters|InvalidValue
    {
        if (Words::of($query->words) === []) {
            return new InvalidValue('words', 'are empty: say what to look for');
        }
        $kind = $query->kind === null ? null : Kind::tryFrom($query->kind);
        if ($query->kind !== null && $kind === null) {
            return Kind::refused($query->kind);
        }
        $minds = match ($query->mind) {
            'owner' => [Mind::Owner],
            'claude' => [Mind::Claude],
            'both' => [Mind::Owner, Mind::Claude],
            default => new InvalidValue('mind', "\"{$query->mind}\" is not owner, claude or both"),
        };
        if ($minds instanceof InvalidValue) {
            return $minds;
        }
        $from = self::moment($query->happenedFrom, 'happened_from');
        if ($from instanceof InvalidValue) {
            return $from;
        }
        $to = self::moment($query->happenedTo, 'happened_to');
        if ($to instanceof InvalidValue) {
            return $to;
        }
        $most = $query->most ?? self::USUAL;
        if ($most < 1 || $most > self::MOST) {
            return new InvalidValue('most', 'is not 1 to ' . self::MOST);
        }

        return new SearchFilters($query->words, $minds, $kind, $from, $to, $query->deleted, $most);
    }

    private static function moment(?string $moment, string $field): DateTimeImmutable|InvalidValue|null
    {
        return $moment === null ? null : Moment::given($moment, $field);
    }

    /**
     * @param list<string> $words
     * @return list<string>
     */
    private static function matchedIn(SearchHit $hit, array $words): array
    {
        $in = [];
        if (self::holds($hit->title, $words)) {
            $in[] = 'title';
        }
        foreach ($hit->aliases as $alias) {
            if (self::holds($alias, $words)) {
                $in[] = "alias \"{$alias}\"";
            }
        }
        if (self::holds($hit->notes, $words)) {
            $in[] = 'a note';
        }
        if (self::holds($hit->evidence, $words)) {
            $in[] = 'its evidence';
        }

        return $in === [] ? ['a near spelling'] : $in;
    }

    /**
     * Whether the text holds one of the words' stems, anywhere, without accents: a word without
     * its last two letters, three at least ("futni" holds in "futás", "szerviz" in
     * "kerékpárszerviz", "vízórát" in "Vízóra").
     *
     * @param list<string> $words
     */
    private static function holds(string $text, array $words): bool
    {
        $text = Words::folded($text);
        foreach ($words as $word) {
            $stem = mb_substr($word, 0, max(3, mb_strlen($word) - 2));
            if (str_contains($text, $stem)) {
                return true;
            }
        }

        return false;
    }
}
