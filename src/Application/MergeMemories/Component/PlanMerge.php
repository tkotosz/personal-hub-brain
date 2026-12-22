<?php

declare(strict_types=1);

namespace App\Application\MergeMemories\Component;

use App\Application\MergeMemories\Data\MemoriesToMerge;
use App\Application\MergeMemories\Data\MergePlan;
use App\Application\MergeMemories\Data\MergeSummary;
use App\Application\MergeMemories\Error\BothLed;
use App\Application\MergeMemories\Error\DifferentKinds;
use App\Application\MergeMemories\Error\DifferentMinds;
use App\Application\MergeMemories\Error\KeepTheLed;
use App\Application\MergeMemories\Error\SameMemory;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Memories;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\RowKey;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\Alias;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Json;
use App\Domain\Memory\Link;
use App\Domain\Memory\LinkStatus;
use App\Domain\Memory\LinkType;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Moment;
use App\Domain\Memory\Row;
use LogicException;
use Psr\Clock\ClockInterface;
use RuntimeException;

/**
 * The changes that merge one memory (B) into another (A), as one action:
 *
 * - B's notes, references and aliases move to A (an alias A has already is dropped);
 * - B's links, from it and to it, move to A; a link between the two is dropped, and so is a link A
 *   has already (when one of the two is confirmed and the other proposed, the confirmed one stays);
 * - memories pointing at B (their origin, where they happened or were recorded) point at A; A
 *   pointing at B points nowhere;
 * - A keeps its fields and fills those it lacks from B: why, when it applies, when and where it
 *   happened and its shape (unless A's leading service fills them), and the properties A has none
 *   of;
 * - B gets a `merged_into` link to A and is deleted.
 *
 * Refused for one memory twice, two kinds, two minds, a deleted memory, two memories that both
 * hold a reference of their kind's leading service, and when only B holds one (keep B instead).
 */
final readonly class PlanMerge
{
    /** The pointer columns of a memory row, each pair naming a memory. */
    private const array POINTERS = [
        ['origin_mind', 'origin_id'],
        ['happened_in_mind', 'happened_in_id'],
        ['recorded_in_mind', 'recorded_in_id'],
    ];

    /** The fields A fills from B when it lacks them, and the columns each is. */
    private const array FREE_FIELDS = [
        'why' => ['why'],
        'applies_when' => ['applies_when'],
    ];

    /** The fields A fills from B when it lacks them, unless its leading service fills them. */
    private const array LED_FIELDS = [
        'time' => ['happened_from', 'happened_to'],
        'place' => ['happened_in_mind', 'happened_in_id'],
        'shape' => ['happened_shape'],
    ];

    public function __construct(private Memories $memories, private MemoryStore $store, private ClockInterface $clock)
    {
    }

    public function __invoke(
        MemoriesToMerge $merge,
    ): MergePlan|InvalidValue|NotFound|MemoryIsDeleted|SameMemory|DifferentKinds|DifferentMinds|BothLed|KeepTheLed {
        $keep = $this->memories->live($merge->by, $merge->keep, 'into');
        if (!$keep instanceof Memory) {
            return $keep;
        }
        $gone = $this->memories->live($merge->by, $merge->merge, 'memory');
        if (!$gone instanceof Memory) {
            return $gone;
        }
        $refused = $this->refusal($keep, $gone);
        if ($refused !== null) {
            return $refused;
        }
        $plan = new MergeTally();
        // what another agent has on it moves along, and is not told
        $untold = new MergeTally();
        foreach ($this->rowsOf($gone->ref) as $row) {
            $this->move($row, $keep, $gone, $this->isOpen($row, $merge->by->maker) ? $plan : $untold);
        }
        $kept = $this->filled($keep, $gone, $plan);
        if ($kept instanceof InvalidValue) {
            return $kept;
        }
        $mark = $this->mergedInto($gone, $keep, $merge);
        if ($mark instanceof InvalidValue) {
            return $mark;
        }
        $now = Moment::write($this->clock->now());
        $changes = [
            ...$plan->changes,
            ...$untold->changes,
            ...($kept === $keep->toRow() ? [] : [RowChange::update(Table::Memories, $keep->toRow(), $kept)]),
            RowChange::add(Table::Links, $mark),
            RowChange::update(Table::Memories, $gone->toRow(), [...$gone->toRow(), 'deleted_at' => $now]),
        ];

        return new MergePlan(
            $merge->by,
            "merge {$gone->kind->value} \"{$gone->title}\" into \"{$keep->title}\"",
            $changes,
            new MergeSummary(
                $keep->ref,
                $keep->title,
                $gone->ref,
                $gone->title,
                $plan->notes,
                $plan->references,
                $plan->aliases,
                $plan->links,
                $plan->pointing,
                $plan->dropped,
                $plan->filled,
            ),
            $merge->preview,
        );
    }

    private function refusal(
        Memory $keep,
        Memory $gone,
    ): SameMemory|DifferentKinds|DifferentMinds|BothLed|KeepTheLed|null {
        if ($keep->ref->equals($gone->ref)) {
            return new SameMemory($keep->ref);
        }
        if ($keep->ref->mind !== $gone->ref->mind) {
            return new DifferentMinds($keep->ref, $gone->ref);
        }
        if ($keep->kind !== $gone->kind) {
            return new DifferentKinds($keep->kind, $gone->kind);
        }
        $service = $keep->kind->leadingService();
        if ($service === null || !$this->isLed($gone->ref, $service)) {
            return null;
        }

        return $this->isLed($keep->ref, $service) ? new BothLed($service) : new KeepTheLed($gone->ref, $service);
    }

    /**
     * Whether the memory holds a reference of this hub service (its kind's leading service).
     *
     * @throws RuntimeException the store is down
     */
    private function isLed(MemoryRef $memory, string $service): bool
    {
        foreach ($this->store->referencesOf($memory) as $reference) {
            if ($reference->isOf($service)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The rows pointing at the memory, each once.
     *
     * @return list<RowKey>
     */
    private function rowsOf(MemoryRef $memory): array
    {
        $rows = [];
        foreach ($this->store->rowsPointingAt($memory) as $row) {
            $rows[$row->asString()] = $row;
        }

        return array_values($rows);
    }

    private function move(RowKey $row, Memory $keep, Memory $gone, MergeTally $plan): void
    {
        match ($row->table) {
            Table::Notes => $this->moveNote($row, $keep, $plan),
            Table::References => $this->moveReference($row, $keep, $plan),
            Table::Aliases => $this->moveAlias($row, $keep, $plan),
            Table::Links => $this->moveLink($row, $keep, $gone, $plan),
            Table::Memories => $this->repoint($row, $keep, $gone, $plan),
            // no filter rule points at a memory
            Table::FilterRules => throw new LogicException('A filter rule points at a memory'),
        };
    }

    /**
     * Whether this maker reaches the row, and for a link the memory at its end.
     *
     * @throws RuntimeException the store is down
     */
    private function isOpen(RowKey $row, Maker $maker): bool
    {
        $to = $row->table === Table::Links ? $this->store->link($row->mind, $row->id)?->to->mind : null;

        return $maker->reaches($row->mind) && ($to === null || $maker->reaches($to));
    }

    private function moveNote(RowKey $row, Memory $keep, MergeTally $plan): void
    {
        $note = $this->store->note($row->mind, $row->id);
        if ($note === null) {
            return;
        }
        $plan->changes[] = self::movedTo($keep, Table::Notes, $note->toRow());
        $plan->notes++;
    }

    private function moveReference(RowKey $row, Memory $keep, MergeTally $plan): void
    {
        $reference = $this->store->reference($row->mind, $row->id);
        if ($reference === null) {
            return;
        }
        $plan->changes[] = self::movedTo($keep, Table::References, $reference->toRow());
        $plan->references[] = $reference->address;
    }

    private function moveAlias(RowKey $row, Memory $keep, MergeTally $plan): void
    {
        $alias = $this->store->alias($row->mind, $row->id);
        if ($alias === null) {
            return;
        }
        $known = array_filter(
            $this->store->aliasesOf($keep->ref),
            static fn (Alias $kept): bool => $kept->isNamed($alias->name),
        );
        if ($known !== []) {
            $plan->changes[] = RowChange::remove(Table::Aliases, $alias->toRow());
            $plan->dropped[] = "alias \"{$alias->name}\": \"{$keep->title}\" has it already";

            return;
        }
        $plan->changes[] = self::movedTo($keep, Table::Aliases, $alias->toRow());
        $plan->aliases++;
    }

    private function moveLink(RowKey $row, Memory $keep, Memory $gone, MergeTally $plan): void
    {
        $link = $this->store->link($row->mind, $row->id);
        if ($link === null) {
            return;
        }
        $from = $link->from->equals($gone->ref) ? $keep->ref : $link->from;
        $to = $link->to->equals($gone->ref) ? $keep->ref : $link->to;
        if ($from->equals($to)) {
            $plan->changes[] = RowChange::remove(Table::Links, $link->toRow());
            $plan->dropped[] = "link {$link->type->value} between the two";

            return;
        }
        $moved = [...$link->toRow(), 'from_id' => $from->id->asString(), ...Row::memoryColumns('to', $to)];
        $existing = $this->store->linkBetween($from, $to, $link->type)
            ?? ($link->type->isMutual() ? $this->store->linkBetween($to, $from, $link->type) : null);
        if ($existing === null) {
            $plan->changes[] = RowChange::update(Table::Links, $link->toRow(), $moved);
            $plan->links++;

            return;
        }
        $other = $this->title($link->from->equals($gone->ref) ? $link->to : $link->from);
        if ($existing->status === LinkStatus::Proposed && $link->status === LinkStatus::Confirmed) {
            $plan->changes[] = RowChange::remove(Table::Links, $existing->toRow());
            $plan->changes[] = RowChange::update(Table::Links, $link->toRow(), $moved);
            $plan->links++;
            $plan->dropped[] = "link {$link->type->value} \"{$other}\" proposed on \"{$keep->title}\": "
                . 'the confirmed one moves in its place';

            return;
        }
        $plan->changes[] = RowChange::remove(Table::Links, $link->toRow());
        $plan->dropped[] = "link {$link->type->value} \"{$other}\": \"{$keep->title}\" has it already";
    }

    /** Another memory pointing at B points at A; A itself is changed with its fields (filled()). */
    private function repoint(RowKey $row, Memory $keep, Memory $gone, MergeTally $plan): void
    {
        if ($row->id->equals($keep->ref->id) || $row->id->equals($gone->ref->id)) {
            return;
        }
        $memory = $this->store->memory(new MemoryRef($row->mind, $row->id));
        if ($memory === null) {
            return;
        }
        $before = $memory->toRow();
        $after = self::pointersMoved($before, $gone->ref, $keep->ref);
        if ($after !== $before) {
            $plan->changes[] = RowChange::update(Table::Memories, $before, $after);
            $plan->pointing++;
        }
    }

    /**
     * A's row after the merge: pointing nowhere where it pointed at B, and the fields it lacks
     * filled from B.
     *
     * @return array<string, mixed>|InvalidValue
     */
    private function filled(Memory $keep, Memory $gone, MergeTally $plan): array|InvalidValue
    {
        $row = self::pointersMoved($keep->toRow(), $gone->ref, null);
        $from = $gone->toRow();
        $service = $keep->kind->leadingService();
        $locked = $service !== null && $this->isLed($keep->ref, $service);
        $fields = $locked ? self::FREE_FIELDS : [...self::FREE_FIELDS, ...self::LED_FIELDS];
        foreach ($fields as $field => $columns) {
            if ($row[$columns[0]] !== null || $from[$columns[0]] === null) {
                continue;
            }
            if ($field === 'place' && $from['happened_in_id'] === $keep->ref->id->asString()) {
                continue;
            }
            foreach ($columns as $column) {
                $row[$column] = $from[$column];
            }
            $plan->filled[] = $field;
        }
        $added = array_diff_key($gone->properties, $keep->properties);
        if ($added !== []) {
            $row['properties'] = [...$gone->properties, ...$keep->properties];
            $plan->filled[] = 'properties: ' . implode(', ', array_keys($added));
        }
        $after = Memory::fromRow($row);
        if (!$after instanceof Memory) {
            return $after;
        }

        return Json::canonical($after->toRow()) === Json::canonical($keep->toRow()) ? $keep->toRow() : $after->toRow();
    }

    /** @return array<string, mixed>|InvalidValue B's `merged_into` link to A. */
    private function mergedInto(Memory $gone, Memory $keep, MemoriesToMerge $merge): array|InvalidValue
    {
        $link = Link::fromRow([
            'mind' => $gone->ref->mind->value,
            'id' => $this->store->nextId()->asString(),
            'from_id' => $gone->ref->id->asString(),
            ...Row::memoryColumns('to', $keep->ref),
            'type' => LinkType::MergedInto->value,
            'status' => LinkStatus::Confirmed->value,
            'made_by' => $merge->by->maker->value,
            'made_at' => Moment::write($this->clock->now()),
        ]);

        return $link instanceof Link ? $link->toRow() : $link;
    }

    private function title(MemoryRef $memory): string
    {
        return $this->store->memory($memory)->title ?? $memory->asString();
    }

    /**
     * The row of a note, reference or alias, moved to A.
     *
     * @param array<string, mixed> $row
     */
    private static function movedTo(Memory $keep, Table $table, array $row): RowChange
    {
        return RowChange::update($table, $row, [...$row, 'memory_id' => $keep->ref->id->asString()]);
    }

    /**
     * A memory row with each pointer at `$from` pointing at `$to` instead (nowhere when none).
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function pointersMoved(array $row, MemoryRef $from, ?MemoryRef $to): array
    {
        foreach (self::POINTERS as [$mind, $id]) {
            if ($row[$mind] === $from->mind->value && $row[$id] === $from->id->asString()) {
                $row[$mind] = $to?->mind->value;
                $row[$id] = $to?->id->asString();
            }
        }

        return $row;
    }
}
