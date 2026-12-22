<?php

declare(strict_types=1);

namespace App\Application\ChangeMemory\Component;

use App\Application\ChangeMemory\Data\MemoryChanges;
use App\Application\ChangeMemory\Error\FieldLocked;
use App\Application\Shared\Data\MemoryToRecord;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Memories;
use App\Application\Shared\MemoryFields;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryStore;
use RuntimeException;

/**
 * The memory, not deleted, with the fields changed; every field checked again as a whole. On a
 * memory holding a reference of its kind's leading service, the owner and the agents can't change
 * what that service fills (the title, when and where it happened): the service does.
 */
final readonly class ApplyChanges
{
    /** The fields a leading service fills, as row columns, and what each is called. */
    private const array LOCKED = [
        'title' => 'title',
        'happened_from' => 'time',
        'happened_to' => 'time',
        'happened_in_mind' => 'place',
        'happened_in_id' => 'place',
        'happened_shape' => 'shape',
    ];

    public function __construct(private Memories $memories, private MemoryStore $store)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(
        MemoryChanges $changes,
    ): MemoryToRecord|InvalidValue|NotFound|MemoryIsDeleted|FieldLocked {
        $memory = $this->memories->live($changes->by, $changes->memory);
        if (!$memory instanceof Memory) {
            return $memory;
        }
        $columns = MemoryFields::columns($changes->fields);
        if ($columns instanceof InvalidValue) {
            return $columns;
        }
        $old = $memory->toRow();
        if ($changes->by->maker !== Maker::System) {
            $locked = $this->locked($memory, $old, $columns);
            if ($locked !== null) {
                return $locked;
            }
        }
        $changed = Memory::fromRow([...$old, ...$columns]);

        return $changed instanceof InvalidValue
            ? $changed
            : new MemoryToRecord(
                $changes->by,
                "change {$memory->kind->value} \"{$memory->title}\": " . implode(', ', array_keys($changes->fields)),
                $memory,
                $changed,
            );
    }

    /**
     * The first locked field the change touches; none when the memory has no reference of its
     * kind's leading service.
     *
     * @param array<string, mixed> $old
     * @param array<string, mixed> $columns
     * @throws RuntimeException the store is down
     */
    private function locked(Memory $memory, array $old, array $columns): ?FieldLocked
    {
        $service = $memory->kind->leadingService();
        if ($service === null || !$this->hasReferenceOf($memory, $service)) {
            return null;
        }
        foreach (self::LOCKED as $column => $field) {
            if (array_key_exists($column, $columns) && $columns[$column] !== $old[$column]) {
                return new FieldLocked($field, $memory->kind, $service);
            }
        }

        return null;
    }

    /** @throws RuntimeException the store is down */
    private function hasReferenceOf(Memory $memory, string $service): bool
    {
        foreach ($this->store->referencesOf($memory->ref) as $reference) {
            if ($reference->isOf($service)) {
                return true;
            }
        }

        return false;
    }
}
