<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Application\RecentActions\ReadModel\ActionHistory;
use App\Application\RecentActions\ReadModel\ActionPage;
use App\Application\RecentActions\ReadModel\ActionSummary;
use App\Domain\ChangeLog\Action;
use App\Domain\Memory\Id;
use App\Domain\Memory\Maker;
use PDO;
use RuntimeException;
use Safe\DateTimeImmutable;

/** RecentActions' read model in PostgreSQL: the change log's actions, newest first by the order recorded (`seq`). */
final readonly class PostgresActionHistory implements ActionHistory
{
    public function __construct(private PDO $pdo)
    {
    }

    public function page(Maker $reader, int $first, ?Id $after): ActionPage
    {
        [$open, $minds] = self::openTo($reader);
        $before = $after === null ? '' : ' AND a.seq < (SELECT seq FROM actions WHERE id = ?::uuid)';
        $statement = $this->pdo->prepare(
            'SELECT a.id, a.actor, a.reason, a.context, a.at, a.undoes,'
            . ' (SELECT u.id FROM actions u WHERE u.undoes = a.id) AS undone_by,'
            . ' (SELECT count(*) FROM changes c WHERE c.action_id = a.id)::text AS changed_rows'
            . " FROM actions a WHERE {$open}{$before} ORDER BY a.seq DESC LIMIT " . ($first + 1),
        );
        $statement->execute([...$minds, ...($after === null ? [] : [$after->asString()])]);
        $found = PostgresRows::fetched($statement);
        $summaries = array_map(
            static fn (array $row): ActionSummary => new ActionSummary(
                new Action(
                    self::id(self::text($row, 'id')),
                    Maker::from(self::text($row, 'actor')),
                    self::text($row, 'reason'),
                    $row['context'] ?? null,
                    new DateTimeImmutable(self::text($row, 'at')),
                    isset($row['undoes']) ? self::id($row['undoes']) : null,
                ),
                (int) self::text($row, 'changed_rows'),
                isset($row['undone_by']) ? self::id($row['undone_by']) : null,
            ),
            $found,
        );
        $count = $this->pdo->prepare("SELECT count(*)::text AS total FROM actions a WHERE {$open}");
        $count->execute($minds);
        $total = PostgresRows::fetched($count);

        return new ActionPage(
            array_slice($summaries, 0, $first),
            count($summaries) > $first,
            (int) ($total[0]['total'] ?? 0),
        );
    }

    /**
     * What of the change log this maker sees, as RecordedAction::isOpenTo() says it, with its parameters.
     *
     * @return array{string, list<string>}
     */
    private static function openTo(Maker $reader): array
    {
        if (!$reader->isAgent()) {
            return ['true', []];
        }

        return [
            '(a.actor = ? OR NOT EXISTS (SELECT 1 FROM changes c, unnest(ARRAY[c.before, c.after]) AS row,'
            . " unnest(ARRAY[row->>'mind', row->>'to_mind', row->>'origin_mind', row->>'happened_in_mind',"
            . " row->>'recorded_in_mind']) AS named"
            . " WHERE c.action_id = a.id AND named <> ALL (string_to_array(?, ','))))",
            [$reader->value, PostgresRows::mindNames($reader->minds())],
        ];
    }

    /** @param array<string, string|null> $row */
    private static function text(array $row, string $column): string
    {
        return $row[$column] ?? throw new RuntimeException("The database gave no {$column}");
    }

    private static function id(string $id): Id
    {
        $made = Id::from($id);

        return $made instanceof Id ? $made : throw new RuntimeException("An id kept that is not a UUID: {$id}");
    }
}
