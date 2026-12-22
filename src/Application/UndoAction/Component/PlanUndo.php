<?php

declare(strict_types=1);

namespace App\Application\UndoAction\Component;

use App\Application\Shared\Error\NotFound;
use App\Application\UndoAction\Data\ActionToUndo;
use App\Application\UndoAction\Data\UndoToRecord;
use App\Application\UndoAction\Error\AlreadyUndone;
use App\Application\UndoAction\Error\UndoBlocked;
use App\Domain\ChangeLog\Action;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\RowKey;
use App\Domain\Memory\Id;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use RuntimeException;

/**
 * What undoing an action takes: its changes reversed, newest first. Refused as a whole when a
 * later action changed the same rows (an action and the undo that took it back cancel out), when the
 * undo would remove a memory that later rows point at (a note, a link made since), or when what it
 * would put back was added again since (a filter rule, a reference, an alias, a link).
 *
 * An action is undone once. When its undo was undone in turn, the action is back: undoing it
 * again undoes the newest undo of that chain, which takes it back the same way.
 */
final readonly class PlanUndo
{
    public function __construct(private MemoryStore $store, private PlaceTaken $taken)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(ActionToUndo $undo): UndoToRecord|InvalidValue|NotFound|AlreadyUndone|UndoBlocked
    {
        $id = Id::from($undo->action, 'action_id');
        if ($id instanceof InvalidValue) {
            return $id;
        }
        $recorded = $this->store->recorded($id);
        if ($recorded === null || !$recorded->isOpenTo($undo->by->maker)) {
            return new NotFound('action', $undo->action);
        }
        $original = $recorded->action;
        $undoneBy = $recorded->undoneBy;
        while ($undoneBy !== null) {
            $undoOfTheUndo = $this->store->recorded($undoneBy)?->undoneBy;
            $back = $undoOfTheUndo === null ? null : $this->store->recorded($undoOfTheUndo);
            if ($back === null) {
                return new AlreadyUndone($id, $undoneBy);
            }
            $recorded = $back;
            $undoneBy = $recorded->undoneBy;
        }
        $id = $recorded->action->id;
        $changes = array_reverse(array_map(
            static fn (RowChange $change): RowChange => $change->reversed(),
            $recorded->changes,
        ));
        if ($changes === []) {
            return new NotFound('action', $undo->action);
        }
        $rows = array_map(static fn (RowChange $change): RowKey => $change->key, $changes);
        $blockers = self::uncancelled($this->store->laterActionsChanging($id, $rows));
        foreach ($changes as $change) {
            $inTheWay = array_values(array_filter(
                $this->taken->by($change),
                static fn (RowKey $row): bool => !self::among($row, $rows),
            ));
            if ($inTheWay !== []) {
                $blockers = [...$blockers, ...self::uncancelled($this->store->laterActionsChanging($id, $inTheWay))];
            }
            if (!$change->removesAMemory()) {
                continue;
            }
            $dependents = array_values(array_filter(
                $this->store->rowsPointingAt(new MemoryRef($change->key->mind, $change->key->id)),
                static fn (RowKey $row): bool => !self::among($row, $rows),
            ));
            if ($dependents !== []) {
                $blockers = [...$blockers, ...self::uncancelled($this->store->laterActionsChanging($id, $dependents))];
            }
        }
        if ($blockers !== []) {
            return new UndoBlocked(self::once($this->seenBy($undo->by->maker, $blockers)));
        }

        return new UndoToRecord($undo->by, $original, $recorded, $changes);
    }

    /**
     * @param list<Action> $actions
     * @return list<Action> those this maker may know of
     * @throws RuntimeException the store is down
     */
    private function seenBy(Maker $maker, array $actions): array
    {
        return array_values(array_filter(
            $actions,
            fn (Action $action): bool => $this->store->recorded($action->id)?->isOpenTo($maker) ?? false,
        ));
    }

    /**
     * The actions without the pairs that cancel out: an action and the undo that took it back,
     * when both are among them.
     *
     * @param list<Action> $actions
     * @return list<Action>
     */
    private static function uncancelled(array $actions): array
    {
        $ids = array_map(static fn (Action $action): string => $action->id->asString(), $actions);
        $cancelled = [];
        foreach ($actions as $action) {
            if ($action->undoes !== null && in_array($action->undoes->asString(), $ids, true)) {
                $cancelled[] = $action->id->asString();
                $cancelled[] = $action->undoes->asString();
            }
        }

        return array_values(array_filter(
            $actions,
            static fn (Action $action): bool => !in_array($action->id->asString(), $cancelled, true),
        ));
    }

    /** @param list<RowKey> $rows */
    private static function among(RowKey $row, array $rows): bool
    {
        foreach ($rows as $other) {
            if ($other->equals($row)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<Action> $actions
     * @return list<Action> each action once, oldest first
     */
    private static function once(array $actions): array
    {
        $once = [];
        foreach ($actions as $action) {
            $once[$action->id->asString()] = $action;
        }
        usort($once, static fn (Action $a, Action $b): int => $a->at <=> $b->at);

        return $once;
    }
}
