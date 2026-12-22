<?php

declare(strict_types=1);

namespace App\Infrastructure\Memory;

use App\Application\SearchMemories\ReadModel\MemorySearch;
use App\Application\SearchMemories\ReadModel\SearchBranch;
use App\Application\SearchMemories\ReadModel\SearchFilters;
use App\Application\SearchMemories\ReadModel\SearchHit;
use App\Application\SearchMemories\ReadModel\SearchHits;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\Words;
use RuntimeException;

/**
 * SearchMemories' read model over the in-memory store's rows, for the tests. Every word of the
 * search is in the memory's title, aliases, notes or evidence, without accents, inside longer
 * words too: a title match first, then an alias, then a note or the evidence, then the latest (the
 * spelling branch). With the question's meaning, the nearest memories within its distance too (the
 * meaning branch); the two fused by reciprocal rank, as PostgreSQL's search fuses them. It finds
 * what PostgresMemorySearch finds by exact and accent-free spelling and by meaning, not by word
 * forms or a near spelling.
 */
final readonly class InMemoryMemorySearch implements MemorySearch
{
    public function __construct(private InMemoryMemoryStore $store)
    {
    }

    public function search(SearchFilters $filters): SearchHits
    {
        $words = Words::of($filters->words);
        $found = [];
        $near = [];
        foreach ($this->store->table(Table::Memories) as $row) {
            $memory = self::made(Memory::fromRow($row));
            if (!self::passes($memory, $filters)) {
                continue;
            }
            $hit = $this->hit($memory, [SearchBranch::Spelling]);
            $rank = self::rank($hit, $words);
            if ($rank !== null) {
                $found[] = [$rank, $hit];
            }
            $distance = $this->distance($memory, $filters);
            if ($distance !== null) {
                $near[] = [$distance, $memory->ref];
            }
        }
        // the latest first among equals, those without a time last (null sorts lowest, as PostgreSQL's
        // DESC NULLS LAST), then by id
        usort($found, static fn (array $a, array $b): int => $a[0] <=> $b[0]
            ?: $b[1]->happenedFrom <=> $a[1]->happenedFrom
            ?: strcmp($a[1]->memory->id->asString(), $b[1]->memory->id->asString()));

        usort($near, static fn (array $a, array $b): int => $a[0] <=> $b[0]
            ?: strcmp($a[1]->id->asString(), $b[1]->id->asString()));
        $fused = self::fused([
            SearchBranch::Spelling->value => array_map(static fn (array $found): SearchHit => $found[1], $found),
            SearchBranch::Meaning->value => array_map(
                fn (array $near): SearchHit => $this->hitOf($near[1], [SearchBranch::Meaning]),
                array_slice($near, 0, MemorySearch::NEAREST),
            ),
        ]);

        return new SearchHits(array_slice($fused, 0, $filters->most), count($fused));
    }

    /**
     * The branches' lists fused: each memory scores 1 / (60 + its rank) in each list it is in, the
     * highest first; alike, in the order the lists found them (usort keeps the order of equals).
     *
     * @param array<string, list<SearchHit>> $branches
     * @return list<SearchHit>
     */
    private static function fused(array $branches): array
    {
        $scores = [];
        foreach ($branches as $branch => $hits) {
            foreach ($hits as $rank => $hit) {
                $key = $hit->memory->asString();
                $scores[$key] ??= [0.0, $hit, []];
                $scores[$key][0] += 1 / (60 + $rank + 1);
                $scores[$key][2][] = SearchBranch::from($branch);
            }
        }
        usort($scores, static fn (array $a, array $b): int => $b[0] <=> $a[0]);

        return array_map(static fn (array $score): SearchHit => new SearchHit(
            $score[1]->memory,
            $score[1]->kind,
            $score[1]->title,
            $score[1]->aliases,
            $score[1]->notes,
            $score[1]->evidence,
            $score[1]->happenedFrom,
            $score[1]->happenedTo,
            $score[1]->deleted,
            $score[2],
        ), $scores);
    }

    /** How far the memory's vector is from the question's, when it is near enough to be found by meaning. */
    private function distance(Memory $memory, SearchFilters $filters): ?float
    {
        $kept = $this->store->vectorLedger()->kept($memory->ref)[1] ?? null;
        $meaning = $filters->meaning;
        if ($meaning === null || $kept === null || $memory->isDeleted() || $kept->model !== $meaning->question->model) {
            return null;
        }
        $distance = $kept->vector->distanceTo($meaning->question->vector);

        return $distance <= $meaning->maxDistance ? $distance : null;
    }

    private static function passes(Memory $memory, SearchFilters $filters): bool
    {
        $at = $memory->happenedAt;

        return in_array($memory->ref->mind, $filters->minds, true)
            && ($filters->kind === null || $memory->kind === $filters->kind)
            && ($filters->deleted || !$memory->isDeleted())
            && ($filters->from === null || ($at !== null && $at->to >= $filters->from))
            && ($filters->to === null || ($at !== null && $at->from <= $filters->to));
    }

    /**
     * Where the hit holds every word: 0 in its title, 1 in its aliases, 2 anywhere across its
     * title, aliases and notes, 3 only with its evidence; null when a word is nowhere.
     *
     * @param list<string> $words
     */
    private static function rank(SearchHit $hit, array $words): ?int
    {
        $fields = [$hit->title, implode(' ', $hit->aliases), $hit->notes, $hit->evidence];
        if (!self::holds($fields, $words)) {
            return null;
        }

        return array_search(true, [
            self::holds([$fields[0]], $words),
            self::holds([$fields[1]], $words),
            self::holds(array_slice($fields, 0, 3), $words),
            true,
        ], true);
    }

    /**
     * Whether every word is in one of the fields, without accents, inside longer words too.
     *
     * @param list<string> $fields
     * @param list<string> $words
     */
    private static function holds(array $fields, array $words): bool
    {
        foreach ($words as $word) {
            $holding = array_filter(
                $fields,
                static fn (string $field): bool => str_contains(Words::folded($field), $word),
            );
            if ($holding === []) {
                return false;
            }
        }

        return true;
    }

    /** @param non-empty-list<SearchBranch> $foundBy */
    private function hitOf(MemoryRef $ref, array $foundBy): SearchHit
    {
        $memory = $this->store->memory($ref) ?? throw new RuntimeException('A memory kept in memory is gone');

        return $this->hit($memory, $foundBy);
    }

    /** @param non-empty-list<SearchBranch> $foundBy */
    private function hit(Memory $memory, array $foundBy): SearchHit
    {
        $notes = [];
        foreach ($this->store->table(Table::Notes) as $row) {
            if ($row['mind'] === $memory->ref->mind->value && $row['memory_id'] === $memory->ref->id->asString()) {
                $notes[] = is_string($row['text'] ?? null) ? $row['text'] : '';
            }
        }

        return new SearchHit(
            $memory->ref,
            $memory->kind,
            $memory->title,
            array_map(static fn ($alias): string => $alias->name, $this->store->aliasesOf($memory->ref)),
            implode("\n", $notes),
            $memory->origin->evidence ?? '',
            $memory->happenedAt?->from,
            $memory->happenedAt?->to,
            $memory->isDeleted(),
            $foundBy,
        );
    }

    /**
     * @template T of object
     * @param T|InvalidValue $made
     * @return T
     */
    private static function made(object $made): object
    {
        return $made instanceof InvalidValue
            ? throw new RuntimeException("A row kept in memory is not valid: {$made->field} {$made->problem}")
            : $made;
    }
}
