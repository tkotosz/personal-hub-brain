<?php

declare(strict_types=1);

namespace App\Application\CreateMemory\Component;

use App\Application\CreateMemory\Data\NewMemory;
use App\Application\Shared\Data\MemoryToRecord;
use App\Application\Shared\MemoryFields;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Mind;
use App\Domain\Memory\Moment;
use Psr\Clock\ClockInterface;
use RuntimeException;

/**
 * The new memory, every field checked: a new id, recorded now, made by whoever asks. A memory
 * that happened at one moment gives only `happenedFrom`.
 */
final readonly class MakeMemory
{
    public function __construct(private MemoryStore $store, private ClockInterface $clock)
    {
    }

    /** @throws RuntimeException no id can be made */
    public function __invoke(NewMemory $new): MemoryToRecord|InvalidValue
    {
        $mind = Mind::tryFrom($new->mind);
        if ($mind === null) {
            return new InvalidValue('mind', "\"{$new->mind}\" is not a mind: owner, claude, chatgpt, gemini or muse");
        }
        if (!$new->by->maker->reaches($mind)) {
            return new InvalidValue('mind', 'is another agent\'s own: yours and the owner\'s are open to you');
        }
        $columns = MemoryFields::columns([
            'title' => $new->title,
            'why' => $new->why,
            'applies_when' => $new->appliesWhen,
            'origin' => $new->origin,
            'origin_memory' => $new->originMemory,
            'evidence' => $new->evidence,
            'happened_from' => $new->happenedFrom,
            'happened_to' => $new->happenedTo ?? $new->happenedFrom,
            'happened_in' => $new->happenedIn,
            'happened_shape' => $new->happenedShape,
            'recorded_in' => $new->recordedIn,
            'recorded_shape' => $new->recordedShape,
            'properties' => $new->properties,
        ]);
        if ($columns instanceof InvalidValue) {
            return $columns;
        }
        $memory = Memory::fromRow([
            ...$columns,
            'mind' => $mind->value,
            'id' => $this->store->nextId()->asString(),
            'kind' => $new->kind,
            'recorded_at' => Moment::write($this->clock->now()),
            'made_by' => $new->by->maker->value,
            'deleted_at' => null,
        ]);

        return $memory instanceof InvalidValue
            ? $memory
            : new MemoryToRecord($new->by, "create {$memory->kind->value} \"{$memory->title}\"", null, $memory);
    }
}
