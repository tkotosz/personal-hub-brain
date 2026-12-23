<?php

declare(strict_types=1);

namespace App\Domain\ChangeLog;

use App\Domain\Memory\Alias;
use App\Domain\Memory\Id;
use App\Domain\Memory\LinkType;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\Mind;
use App\Domain\Memory\Note;
use App\Domain\Memory\Reference;
use App\Domain\Memory\SearchDocument;
use LogicException;

/**
 * What the brain announces about an action, derived from its row changes and the touched
 * memories as they are after it (both stores use it, so they announce the same).
 *
 * For each touched memory, in every mind: one lifecycle event (`brain.memory.created`, `.merged`,
 * `.deleted`, `.restored`, or `.changed` for anything else). For each touched memory of the
 * owner's mind, then its search document: updated, or deleted when the memory is gone or deleted.
 * An agent's mind is never sent to search.
 */
final class Announcements
{
    private function __construct()
    {
    }

    /**
     * The memories the changes touch, in the order they are first met: a memory's own row; the
     * memory a note, reference or alias is on; both ends of a link; before and after.
     *
     * @param list<RowChange> $changes
     * @return list<MemoryRef>
     * @throws LogicException a row without a mind or an id
     */
    public static function touched(array $changes): array
    {
        $touched = [];
        foreach ($changes as $change) {
            foreach ([$change->before, $change->after] as $row) {
                if ($row === null) {
                    continue;
                }
                foreach (self::refsIn($change->key->table, $row) as $ref) {
                    $touched[$ref->asString()] = $ref;
                }
            }
        }

        return array_values($touched);
    }

    /**
     * @param list<RowChange> $changes
     * @param list<MemoryNow> $now each memory `touched()` names, as it is after the changes
     * @return list<Announcement>
     */
    public static function of(Action $action, array $changes, array $now): array
    {
        $announcements = [];
        foreach ($now as $state) {
            $lifecycle = self::lifecycle($action, $changes, $state);
            if ($lifecycle !== null) {
                $announcements[] = $lifecycle;
            }
            if ($state->ref->mind === Mind::Owner) {
                $announcements[] = $state->memory === null || $state->memory->isDeleted()
                    ? self::searchDocumentDeleted($state->ref)
                    : self::searchDocumentUpdated($state->memory, $state->notes, $state->aliases, $state->references);
            }
        }

        return $announcements;
    }

    /**
     * @param list<Note> $notes oldest first
     * @param list<Alias> $aliases
     * @param list<Reference> $references
     */
    public static function searchDocumentUpdated(
        Memory $memory,
        array $notes,
        array $aliases,
        array $references,
    ): Announcement {
        $document = SearchDocument::of($memory, $notes, $aliases, $references);

        return new Announcement('brain.searchDocument.updated', $document->id, $document->data);
    }

    public static function searchDocumentDeleted(MemoryRef $memory): Announcement
    {
        return new Announcement(
            'brain.searchDocument.deleted',
            $memory->asString(),
            ['type' => 'memory', 'id' => $memory->asString()],
        );
    }

    /** A hub service's proposal has arrived: `brain.proposal.received`, about the proposal, naming its candidate. */
    public static function proposalReceived(string $proposalId, Id $candidate): Announcement
    {
        return new Announcement(
            'brain.proposal.received',
            $proposalId,
            ['proposalId' => $proposalId, 'candidateId' => $candidate->asString()],
        );
    }

    public static function reindexCompleted(string $reindexId, int $count): Announcement
    {
        return new Announcement(
            'brain.searchReindex.completed',
            $reindexId,
            ['reindexId' => $reindexId, 'count' => $count],
        );
    }

    /** @param list<RowChange> $changes */
    private static function lifecycle(Action $action, array $changes, MemoryNow $state): ?Announcement
    {
        $own = self::ownRow($state->ref, $changes);
        $kind = $state->memory?->kind->value ?? self::kindIn($own);
        if ($kind === null) {
            return null;
        }
        $into = null;
        $type = 'changed';
        if ($own !== null) {
            [$type, $into] = self::happenedTo($state->ref, $own, $changes);
        }
        $id = $state->ref->asString();

        return new Announcement("brain.memory.{$type}", $id, [
            'id' => $id,
            'mind' => $state->ref->mind->value,
            'kind' => $kind,
            'actionId' => $action->id->asString(),
            'madeBy' => $action->actor->value,
            ...($into === null ? [] : ['intoId' => $into->asString()]),
        ]);
    }

    /**
     * What the memory's own row change did to it, and for a merge the memory it went into.
     *
     * @param list<RowChange> $changes
     * @return array{string, MemoryRef|null}
     */
    private static function happenedTo(MemoryRef $memory, RowChange $own, array $changes): array
    {
        if ($own->before === null) {
            return ['created', null];
        }
        if ($own->after === null) {
            return ['deleted', null];
        }
        $wasDeleted = ($own->before['deleted_at'] ?? null) !== null;
        $isDeleted = ($own->after['deleted_at'] ?? null) !== null;
        if ($isDeleted && !$wasDeleted) {
            $into = self::mergedInto($memory, $changes);

            return $into === null ? ['deleted', null] : ['merged', $into];
        }

        return $wasDeleted && !$isDeleted ? ['restored', null] : ['changed', null];
    }

    /**
     * The memory a `merged_into` link added by these changes takes this one into.
     *
     * @param list<RowChange> $changes
     */
    private static function mergedInto(MemoryRef $memory, array $changes): ?MemoryRef
    {
        foreach ($changes as $change) {
            $link = $change->after;
            if (
                $change->key->table === Table::Links && $change->before === null && $link !== null
                && ($link['type'] ?? null) === LinkType::MergedInto->value
                && self::ref($link['mind'] ?? null, $link['from_id'] ?? null)->equals($memory)
            ) {
                return self::ref($link['to_mind'] ?? null, $link['to_id'] ?? null);
            }
        }

        return null;
    }

    /** @param list<RowChange> $changes */
    private static function ownRow(MemoryRef $memory, array $changes): ?RowChange
    {
        foreach ($changes as $change) {
            if (
                $change->key->table === Table::Memories && $change->key->mind === $memory->mind
                && $change->key->id->equals($memory->id)
            ) {
                return $change;
            }
        }

        return null;
    }

    private static function kindIn(?RowChange $own): ?string
    {
        $kind = $own?->after['kind'] ?? $own?->before['kind'] ?? null;

        return is_string($kind) ? $kind : null;
    }

    /**
     * @param array<string, mixed> $row
     * @return list<MemoryRef>
     */
    private static function refsIn(Table $table, array $row): array
    {
        return match ($table) {
            Table::Memories => [self::ref($row['mind'] ?? null, $row['id'] ?? null)],
            Table::Notes, Table::References, Table::Aliases => [
                self::ref($row['mind'] ?? null, $row['memory_id'] ?? null),
            ],
            Table::Links => [
                self::ref($row['mind'] ?? null, $row['from_id'] ?? null),
                self::ref($row['to_mind'] ?? null, $row['to_id'] ?? null),
            ],
            // the owner's filter rules are no memory's: they announce nothing
            Table::FilterRules => [],
        };
    }

    private static function ref(mixed $mind, mixed $id): MemoryRef
    {
        $mind = Mind::tryFrom(is_string($mind) ? $mind : '');
        $id = Id::from(is_string($id) ? $id : '');

        return $mind !== null && $id instanceof Id
            ? new MemoryRef($mind, $id)
            : throw new LogicException('A row that names a memory without its mind and id');
    }
}
