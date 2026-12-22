<?php

declare(strict_types=1);

namespace App\Domain\Memory;

use App\Domain\ChangeLog\Action;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\ChangeLog\RecordedAction;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\RowKey;
use DateTimeImmutable;
use RuntimeException;

/**
 * Where memories, their notes, references, aliases and links are kept, with the change log of
 * every change to them. A change is recorded as an action of row changes, all made or none. The
 * use cases that only read have read models of their own. It can be down, as a database can: that
 * throws.
 */
interface MemoryStore
{
    /**
     * An id for something new: never given before, sortable by time (UUIDv7).
     *
     * @throws RuntimeException no random data to make it from
     */
    public function nextId(): Id;

    /** @throws RuntimeException */
    public function memory(MemoryRef $ref): ?Memory;

    /**
     * The memories of this kind in this mind that started within the span (both ends included),
     * deleted ones left out, the earliest first (then by id).
     *
     * @return list<Memory>
     * @throws RuntimeException
     */
    public function startingBetween(Mind $mind, Kind $kind, DateTimeImmutable $from, DateTimeImmutable $to): array;

    /** @throws RuntimeException */
    public function note(Mind $mind, Id $id): ?Note;

    /**
     * The notes a memory holds, oldest first.
     *
     * @return list<Note>
     * @throws RuntimeException
     */
    public function notesOf(MemoryRef $memory): array;

    /** @throws RuntimeException */
    public function reference(Mind $mind, Id $id): ?Reference;

    /**
     * The reference with this address in one of these minds; when several have one, that of the mind
     * named first.
     *
     * @param non-empty-list<Mind> $minds
     * @throws RuntimeException
     */
    public function referenceAt(string $address, array $minds): ?Reference;

    /**
     * The reference with this address in that mind only.
     *
     * @phpstan-impure
     * @throws RuntimeException
     */
    public function referenceIn(Mind $mind, string $address): ?Reference;

    /**
     * The references a memory holds, oldest first.
     *
     * @return list<Reference>
     * @throws RuntimeException
     */
    public function referencesOf(MemoryRef $memory): array;

    /** @throws RuntimeException */
    public function alias(Mind $mind, Id $id): ?Alias;

    /**
     * @return list<Alias>
     * @throws RuntimeException
     */
    public function aliasesOf(MemoryRef $memory): array;

    /** @throws RuntimeException */
    public function link(Mind $mind, Id $id): ?Link;

    /** @throws RuntimeException */
    public function linkBetween(MemoryRef $from, MemoryRef $to, LinkType $type): ?Link;

    /**
     * The links of this type that start from the memory, oldest first.
     *
     * @return list<Link>
     * @throws RuntimeException
     */
    public function linksFrom(MemoryRef $from, LinkType $type): array;

    /**
     * Makes the changes as one action and records them in the change log, in one transaction:
     * all of them, or, when a row is no longer as a change's `before` says, none
     * (ChangedMeanwhile, naming the rows). In the same transaction it announces what changed
     * (`Announcements`): the lifecycle events of the memories the changes touch, and the search
     * documents of the owner's.
     *
     * @param non-empty-list<RowChange> $changes
     * @throws RuntimeException
     */
    public function record(Action $action, array $changes): ?ChangedMeanwhile;

    /**
     * Announces the search document of every owner memory that is not deleted, then that the
     * reindex is completed, in one transaction (the memories read in pages).
     *
     * @return int how many documents it announced
     * @throws RuntimeException
     */
    public function resendSearchDocuments(string $reindexId): int;

    /** @throws RuntimeException */
    public function recorded(Id $action): ?RecordedAction;

    /**
     * The actions recorded after this one that changed any of these rows, oldest first.
     *
     * @param list<RowKey> $rows
     * @return list<Action>
     * @throws RuntimeException
     */
    public function laterActionsChanging(Id $after, array $rows): array;

    /**
     * The rows that point at this memory: its notes, references and aliases, the links from it
     * and to it, and the memories naming it as their origin or where they happened or were
     * recorded. Deleted memories' rows too.
     *
     * @return list<RowKey>
     * @throws RuntimeException
     */
    public function rowsPointingAt(MemoryRef $memory): array;
}
