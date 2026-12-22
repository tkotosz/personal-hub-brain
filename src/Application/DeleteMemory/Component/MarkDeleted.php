<?php

declare(strict_types=1);

namespace App\Application\DeleteMemory\Component;

use App\Application\DeleteMemory\Data\MemoryToDelete;
use App\Application\DeleteMemory\Error\AlreadyDeleted;
use App\Application\Shared\Data\MemoryToRecord;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Memories;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Memory;
use App\Domain\Memory\Moment;
use Psr\Clock\ClockInterface;
use RuntimeException;

/**
 * The memory marked deleted, now. It is kept, with everything it had (notes, links, references),
 * so restoring it brings it all back.
 */
final readonly class MarkDeleted
{
    public function __construct(private Memories $memories, private ClockInterface $clock)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(MemoryToDelete $delete): MemoryToRecord|InvalidValue|NotFound|AlreadyDeleted
    {
        $memory = $this->memories->any($delete->by, $delete->memory);
        if (!$memory instanceof Memory) {
            return $memory;
        }
        if ($memory->isDeleted()) {
            return new AlreadyDeleted($memory->ref);
        }
        $deleted = Memory::fromRow([...$memory->toRow(), 'deleted_at' => Moment::write($this->clock->now())]);

        return $deleted instanceof InvalidValue
            ? $deleted
            : new MemoryToRecord($delete->by, "delete {$memory->kind->value} \"{$memory->title}\"", $memory, $deleted);
    }
}
