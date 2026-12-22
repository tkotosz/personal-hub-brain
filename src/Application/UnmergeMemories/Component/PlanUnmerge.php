<?php

declare(strict_types=1);

namespace App\Application\UnmergeMemories\Component;

use App\Application\Shared\Error\NotFound;
use App\Application\UnmergeMemories\Data\MergeToTakeBack;
use App\Application\UnmergeMemories\Data\UnmergePlan;
use App\Application\UnmergeMemories\Error\MergeTakenBack;
use App\Application\UnmergeMemories\Error\NotAMerge;
use App\Domain\ChangeLog\RecordedAction;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\RowKey;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\Id;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Json;
use App\Domain\Memory\Link;
use App\Domain\Memory\LinkType;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use LogicException;

/**
 * What taking a merge back takes, read from the merge's own changes and the rows as they are now:
 *
 * - the memory merged away (B) is restored and its `merged_into` link removed;
 * - the notes, references, aliases and links the merge moved to the kept memory (A) and that are
 *   still there move back; what the merge dropped comes back (a link only while both its ends
 *   exist and no such link was made since);
 * - each field the merge changed on a memory (A's filled fields, another memory's pointer at B) is
 *   set back, unless it changed again since.
 *
 * What arrived on A after the merge stays on A. Refused for an action that is no merge, and for a
 * merge undone or unmerged before.
 */
final readonly class PlanUnmerge
{
    public function __construct(private MemoryStore $store)
    {
    }

    public function __invoke(MergeToTakeBack $unmerge): UnmergePlan|InvalidValue|NotFound|NotAMerge|MergeTakenBack
    {
        $id = Id::from($unmerge->merge, 'action_id');
        if ($id instanceof InvalidValue) {
            return $id;
        }
        $recorded = $this->store->recorded($id);
        if ($recorded === null || !$recorded->isOpenTo($unmerge->by->maker)) {
            return new NotFound('action', $unmerge->merge);
        }
        $mark = self::mark($recorded);
        if ($mark === null) {
            return new NotAMerge($id);
        }
        [$link, $back, $kept] = $mark;
        $memory = $this->store->memory($back);
        $current = $this->current($link->key);
        if ($recorded->undoneBy !== null || $current === null || $memory === null || !$memory->isDeleted()) {
            return new MergeTakenBack($id);
        }
        $changes = [RowChange::update(Table::Memories, $memory->toRow(), [...$memory->toRow(), 'deleted_at' => null])];
        $taken = array_values(array_filter(
            $recorded->changes,
            static fn (RowChange $change): bool => !$change->key->equals($link->key)
                && !$change->key->equals(self::key($back)),
        ));
        // first what moved goes back, then what was removed comes back: a removed link is checked
        // against the links as they will be, not against one this unmerge moves away
        $movedAway = [];
        foreach ($taken as $change) {
            if ($change->before === null || $change->after === null) {
                continue;
            }
            $reversal = $this->movedBack($change->key, $change->before, $change->after, $back, $kept);
            if ($reversal !== null) {
                $changes[] = $reversal;
                $movedAway[] = $reversal->key->asString();
            }
        }
        foreach ($taken as $change) {
            if ($change->before === null || $change->after !== null) {
                continue;
            }
            $reversal = $this->cameBack($change->key, $change->before, $movedAway);
            if ($reversal !== null) {
                $changes[] = $reversal;
            }
        }
        $changes[] = RowChange::remove(Table::Links, $current);

        return new UnmergePlan(
            $unmerge->by,
            "unmerge {$memory->kind->value} \"{$memory->title}\" from \"{$this->title($kept)}\"",
            $changes,
            $id,
            $kept,
            $back,
        );
    }

    /**
     * The merge's `merged_into` link (its change), the memory merged away and the memory kept;
     * none when the action made no such link.
     *
     * @return array{RowChange, MemoryRef, MemoryRef}|null
     */
    private static function mark(RecordedAction $recorded): ?array
    {
        foreach ($recorded->changes as $change) {
            $row = $change->after;
            if ($change->key->table !== Table::Links || $change->before !== null || $row === null) {
                continue;
            }
            $link = Link::fromRow($row);
            if ($link instanceof Link && $link->type === LinkType::MergedInto) {
                return [$change, $link->from, $link->to];
            }
        }

        return null;
    }

    /**
     * A row the merge removed, added again; none when it can't come back now.
     *
     * @param array<string, mixed> $row the row as the merge removed it
     * @param list<string> $movedAway the rows this unmerge moves (a link moved away no longer stands in the way)
     */
    private function cameBack(RowKey $key, array $row, array $movedAway): ?RowChange
    {
        return $this->current($key) === null && $this->canComeBack($key->table, $row, $movedAway)
            ? RowChange::add($key->table, $row)
            : null;
    }

    /**
     * The change that takes back one of the merge's updates, as things are now; none when nothing is left to.
     *
     * @param array<string, mixed> $before the row before the merge
     * @param array<string, mixed> $after the row the merge made
     */
    private function movedBack(RowKey $key, array $before, array $after, MemoryRef $back, MemoryRef $kept): ?RowChange
    {
        $now = $this->current($key);
        if ($now === null) {
            return null;
        }
        $wanted = match ($key->table) {
            Table::Notes, Table::References, Table::Aliases => $now['memory_id'] === $kept->id->asString()
                ? [...$now, 'memory_id' => $back->id->asString()]
                : $now,
            Table::Links => self::linkBack($before, $now, $back, $kept),
            Table::Memories => $this->fieldsBack($before, $after, $now),
            // a merge never changes a filter rule
            Table::FilterRules => throw new LogicException('A merge changed a filter rule'),
        };

        return Json::canonical($wanted) === Json::canonical($now)
            ? null
            : RowChange::update($key->table, $now, $wanted);
    }

    /**
     * A link the merge moved, with the end it moved from B to A at B again (when it is still at A).
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $now
     * @return array<string, mixed>
     */
    private static function linkBack(array $before, array $now, MemoryRef $back, MemoryRef $kept): array
    {
        $id = $back->id->asString();
        if ($before['from_id'] === $id && $now['from_id'] === $kept->id->asString()) {
            $now['from_id'] = $id;
        }
        $atKept = $now['to_mind'] === $kept->mind->value && $now['to_id'] === $kept->id->asString();
        if ($before['to_id'] === $id && $atKept) {
            $now['to_id'] = $id;
        }

        return $now;
    }

    /**
     * A memory with each column the merge changed set back, unless it changed again since; as it
     * is when that wouldn't make a valid memory.
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @param array<string, mixed> $now
     * @return array<string, mixed>
     */
    private function fieldsBack(array $before, array $after, array $now): array
    {
        $back = $now;
        foreach ($after as $column => $value) {
            $unchangedSince = Json::canonical($now[$column] ?? null) === Json::canonical($value);
            if ($unchangedSince && Json::canonical($before[$column] ?? null) !== Json::canonical($value)) {
                $back[$column] = $before[$column] ?? null;
            }
        }
        $memory = Memory::fromRow($back);

        return $memory instanceof Memory ? $memory->toRow() : $now;
    }

    /**
     * Whether a row the merge removed can come back: a link only while both its ends exist and
     * they have no such link now.
     *
     * @param array<string, mixed> $row
     * @param list<string> $movedAway the rows this unmerge moves
     */
    private function canComeBack(Table $table, array $row, array $movedAway): bool
    {
        if ($table !== Table::Links) {
            return true;
        }
        $link = Link::fromRow($row);
        if (!$link instanceof Link) {
            return false;
        }

        return $this->store->memory($link->from) !== null && $this->store->memory($link->to) !== null
            && self::isFree($this->store->linkBetween($link->from, $link->to, $link->type), $movedAway)
            && (!$link->type->isMutual()
                || self::isFree($this->store->linkBetween($link->to, $link->from, $link->type), $movedAway));
    }

    /**
     * Whether no link stands where one would come back: none is there, or the one there moves away.
     *
     * @param list<string> $movedAway
     */
    private static function isFree(?Link $there, array $movedAway): bool
    {
        return $there === null
            || in_array((new RowKey(Table::Links, $there->mind, $there->id))->asString(), $movedAway, true);
    }

    /** @return array<string, mixed>|null the row as it is now; none when it is gone */
    private function current(RowKey $key): ?array
    {
        return match ($key->table) {
            Table::Memories => $this->store->memory(new MemoryRef($key->mind, $key->id))?->toRow(),
            Table::Notes => $this->store->note($key->mind, $key->id)?->toRow(),
            Table::References => $this->store->reference($key->mind, $key->id)?->toRow(),
            Table::Aliases => $this->store->alias($key->mind, $key->id)?->toRow(),
            Table::Links => $this->store->link($key->mind, $key->id)?->toRow(),
            Table::FilterRules => throw new LogicException('A merge changed a filter rule'),
        };
    }

    private function title(MemoryRef $memory): string
    {
        return $this->store->memory($memory)->title ?? $memory->asString();
    }

    private static function key(MemoryRef $memory): RowKey
    {
        return new RowKey(Table::Memories, $memory->mind, $memory->id);
    }
}
