<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Application\SearchMemories\ReadModel\MemorySearch;
use App\Application\SearchMemories\ReadModel\SearchFilters;
use App\Application\SearchMemories\ReadModel\SearchHit;
use App\Application\SearchMemories\ReadModel\SearchHits;
use App\Domain\Memory\Id;
use App\Domain\Memory\Kind;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\Mind;
use App\Domain\Memory\Moment;
use DateTimeImmutable;
use PDO;
use RuntimeException;

/**
 * SearchMemories' read model in PostgreSQL (`memory_search`, migrations/005-search.sql): three
 * branches, each ranked on its own, fused by reciprocal rank (each memory scores 1 / (60 + its
 * rank) in every branch that found it):
 *
 * - full text with the Hungarian configuration (word forms: "vízórát" finds "vízóra");
 * - full text with the English one (English word forms, which the Hungarian one misses);
 * - accent-free trigrams (`<%`, pg_trgm's word similarity), each word of the search on its own:
 *   "vizora" finds "vízóra", "szerviz" finds "kerékpárszerviz", a small typo still finds.
 *
 * An exact match is found by a full-text branch and the trigram one, so it ranks above a match
 * only the trigrams found. A title weighs more than an alias, an alias more than a note or the
 * evidence; when two rank alike, the one whose title matches better comes first, then its aliases,
 * then the latest.
 */
final readonly class PostgresMemorySearch implements MemorySearch
{
    private const string MOMENT = 'YYYY-MM-DD"T"HH24:MI:SS.US"+00:00"';

    private const string SEARCH = <<<'SQL'
        WITH q AS (
            SELECT websearch_to_tsquery('hungarian', :words) AS hungarian,
                websearch_to_tsquery('english', :words) AS english,
                brain_flat(:words) AS flat,
                array_remove(regexp_split_to_array(brain_flat(:words), '[^[:alnum:]]+'), '') AS words
        ),
        candidates AS (
            SELECT s.*,
                word_similarity(q.flat, brain_flat(s.title)) AS in_title,
                word_similarity(q.flat, brain_flat(array_to_string(s.aliases, ' '))) AS in_aliases
            FROM memory_search s, q
            WHERE s.mind = ANY (string_to_array(:minds, ','))
                AND (CAST(:kind AS text) IS NULL OR s.kind = :kind)
                AND (CAST(:deleted AS boolean) OR NOT s.deleted)
                AND (CAST(:from AS timestamptz) IS NULL OR s.happened_to >= CAST(:from AS timestamptz))
                AND (CAST(:to AS timestamptz) IS NULL OR s.happened_from <= CAST(:to AS timestamptz))
        ),
        ranked AS (
            SELECT mind, memory_id, row_number() OVER (
                ORDER BY ts_rank_cd(c.hungarian, q.hungarian) DESC,
                    in_title DESC, in_aliases DESC, happened_from DESC NULLS LAST, memory_id
            ) AS rank
            FROM candidates c, q WHERE c.hungarian @@ q.hungarian
            UNION ALL
            SELECT mind, memory_id, row_number() OVER (
                ORDER BY ts_rank_cd(c.english, q.english) DESC,
                    in_title DESC, in_aliases DESC, happened_from DESC NULLS LAST, memory_id
            )
            FROM candidates c, q WHERE c.english @@ q.english
            UNION ALL
            SELECT mind, memory_id, row_number() OVER (
                ORDER BY (SELECT avg(word_similarity(w, c.flat)) FROM unnest(q.words) AS w) DESC,
                    in_title DESC, in_aliases DESC, happened_from DESC NULLS LAST, memory_id
            )
            FROM candidates c, q
            WHERE NOT EXISTS (SELECT 1 FROM unnest(q.words) AS w WHERE NOT (w <% c.flat))
        ),
        fused AS (
            SELECT mind, memory_id, sum(1.0 / (60 + rank)) AS score FROM ranked GROUP BY mind, memory_id
        )
        SELECT s.mind, s.memory_id, s.kind, s.title, array_to_json(s.aliases) AS aliases, s.notes, s.evidence,
            to_char(s.happened_from AT TIME ZONE 'UTC', :moment) AS happened_from,
            to_char(s.happened_to AT TIME ZONE 'UTC', :moment) AS happened_to,
            s.deleted::text AS deleted, count(*) OVER ()::text AS total
        FROM fused f JOIN candidates s USING (mind, memory_id)
        ORDER BY f.score DESC, s.in_title DESC, s.in_aliases DESC, s.happened_from DESC NULLS LAST, s.memory_id
        LIMIT :most
        SQL;

    public function __construct(private PDO $pdo)
    {
    }

    public function search(SearchFilters $filters): SearchHits
    {
        $statement = $this->pdo->prepare(self::SEARCH);
        $statement->execute([
            'words' => $filters->words,
            'minds' => implode(',', array_map(static fn (Mind $mind): string => $mind->value, $filters->minds)),
            'kind' => $filters->kind?->value,
            'deleted' => $filters->deleted ? 'true' : 'false',
            'from' => $filters->from === null ? null : Moment::write($filters->from),
            'to' => $filters->to === null ? null : Moment::write($filters->to),
            'moment' => self::MOMENT,
            'most' => (string) $filters->most,
        ]);
        $rows = PostgresRows::fetched($statement);

        return new SearchHits(array_map(self::hit(...), $rows), (int) ($rows[0]['total'] ?? 0));
    }

    /** @param array<string, string|null> $row */
    private static function hit(array $row): SearchHit
    {
        $id = Id::from(self::text($row, 'memory_id'));
        if (!$id instanceof Id) {
            throw new RuntimeException('A memory id that is not one');
        }

        return new SearchHit(
            new MemoryRef(Mind::from(self::text($row, 'mind')), $id),
            Kind::from(self::text($row, 'kind')),
            self::text($row, 'title'),
            array_values(array_filter(PostgresRows::decoded(self::text($row, 'aliases')), is_string(...))),
            self::text($row, 'notes'),
            self::text($row, 'evidence'),
            self::moment($row['happened_from'] ?? null),
            self::moment($row['happened_to'] ?? null),
            self::text($row, 'deleted') === 'true',
        );
    }

    private static function moment(?string $moment): ?DateTimeImmutable
    {
        return $moment === null ? null : PostgresRows::made(Moment::read($moment, 'happened'));
    }

    /** @param array<string, string|null> $row */
    private static function text(array $row, string $column): string
    {
        return $row[$column] ?? throw new RuntimeException("The database gave no {$column}");
    }
}
