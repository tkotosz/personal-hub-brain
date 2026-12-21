<?php

declare(strict_types=1);

namespace App\Application\ImportMemories\Component;

use App\Application\ImportMemories\Data\ImportPlan;
use App\Application\ImportMemories\Data\RowsToImport;
use App\Domain\Memory\Alias;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Link;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\Note;
use App\Domain\Memory\Reference;

/**
 * Each row read as the store reads its own (`<table>[<n>].<column>` naming a row that can't be),
 * and the memories put in an order where a memory comes after the memories of the import it points
 * at (its origin, where it happened, where it was recorded), as the database wants them added.
 */
final readonly class ReadRows
{
    public function __invoke(RowsToImport $rows): ImportPlan|InvalidValue
    {
        $memories = self::all('memories', $rows->memories, Memory::fromRow(...));
        $notes = self::all('notes', $rows->notes, Note::fromRow(...));
        $aliases = self::all('aliases', $rows->aliases, Alias::fromRow(...));
        $references = self::all('references', $rows->references, Reference::fromRow(...));
        $links = self::all('links', $rows->links, Link::fromRow(...));
        foreach ([$memories, $notes, $aliases, $references, $links] as $read) {
            if ($read instanceof InvalidValue) {
                return $read;
            }
        }
        /** @var list<Memory> $memories */
        $ordered = self::pointedAtFirst($memories);
        if ($ordered instanceof InvalidValue) {
            return $ordered;
        }

        /**
         * @var list<Note> $notes
         * @var list<Alias> $aliases
         * @var list<Reference> $references
         * @var list<Link> $links
         */
        return new ImportPlan($rows->by, $ordered, $notes, $aliases, $references, $links, $rows->dryRun);
    }

    /**
     * @template T of object
     * @param list<array<string, mixed>> $rows
     * @param callable(array<string, mixed>): (T|InvalidValue) $read
     * @return list<T>|InvalidValue
     */
    private static function all(string $table, array $rows, callable $read): array|InvalidValue
    {
        $read_ = [];
        foreach ($rows as $n => $row) {
            $item = $read($row);
            if ($item instanceof InvalidValue) {
                return new InvalidValue("{$table}[{$n}].{$item->field}", $item->problem);
            }
            $read_[] = $item;
        }

        return $read_;
    }

    /**
     * @param list<Memory> $memories
     * @return non-empty-list<Memory>|InvalidValue
     */
    private static function pointedAtFirst(array $memories): array|InvalidValue
    {
        $waiting = [];
        foreach ($memories as $memory) {
            $waiting[$memory->ref->asString()] = $memory;
        }
        $ordered = [];
        while ($waiting !== []) {
            $placed = false;
            foreach ($waiting as $ref => $memory) {
                $waitsFor = array_filter(
                    self::pointedAt($memory),
                    static fn (MemoryRef $other): bool => isset($waiting[$other->asString()])
                        && $other->asString() !== $ref,
                );
                if ($waitsFor === []) {
                    $ordered[] = $memory;
                    unset($waiting[$ref]);
                    $placed = true;
                }
            }
            if (!$placed) {
                return new InvalidValue(
                    'memories',
                    'point at each other in a circle: ' . implode(', ', array_keys($waiting)),
                );
            }
        }

        return $ordered === [] ? new InvalidValue('memories', 'is empty: nothing to import') : $ordered;
    }

    /** @return list<MemoryRef> */
    public static function pointedAt(Memory $memory): array
    {
        return array_values(array_filter(
            [$memory->origin->memory, $memory->happenedIn, $memory->recordedIn],
            static fn (?MemoryRef $ref): bool => $ref !== null,
        ));
    }
}
