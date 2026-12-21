<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\RecentActions\ReadModel\ActionPage;
use App\Application\RecentActions\ReadModel\ActionSummary;
use App\Domain\ChangeLog\RecordedAction;
use PersonalHub\Sdk\GraphQL\Connection;

/** The change log's actions in the GraphQL schema's shapes (`BrainAction`, `BrainActionConnection`). */
final readonly class ActionShapes
{
    private function __construct()
    {
    }

    /** @return array<string, mixed> a BrainActionConnection; the cursor holds the page's last action's id */
    public static function connection(ActionPage $page): array
    {
        $nodes = array_map(self::summary(...), $page->actions);
        $last = $page->actions === [] ? null : $page->actions[array_key_last($page->actions)];

        return [
            'nodes' => $nodes,
            'pageInfo' => [
                'hasNextPage' => $page->hasNextPage,
                'endCursor' => $last === null ? null : Connection::encodeCursor($last->action->id->asString()),
            ],
            'totalCount' => $page->total,
        ];
    }

    /** @return array<string, mixed> */
    public static function summary(ActionSummary $summary): array
    {
        $action = $summary->action;

        return [
            'id' => $action->id->asString(),
            'madeBy' => strtoupper($action->actor->value),
            'reason' => $action->reason,
            'context' => $action->context,
            'at' => Shapes::time($action->at),
            'undoes' => $action->undoes?->asString(),
            'undoneBy' => $summary->undoneBy?->asString(),
            'changedRows' => $summary->changedRows,
        ];
    }

    /** @return array<string, mixed> */
    public static function recorded(RecordedAction $recorded): array
    {
        return self::summary(ActionSummary::of($recorded));
    }
}
