<?php

declare(strict_types=1);

namespace App\Application\GetMemory\Component;

use App\Application\GetMemory\Data\WhichMemory;
use App\Application\GetMemory\ReadModel\MemoryView;
use App\Application\GetMemory\ReadModel\MemoryViews;
use App\Application\Shared\Error\NotFound;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\MemoryRef;
use RuntimeException;

/** The memory with everything it has, deleted or not. */
final readonly class FindView
{
    public function __construct(private MemoryViews $views)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(WhichMemory $which): MemoryView|InvalidValue|NotFound
    {
        $ref = MemoryRef::from($which->memory);
        if ($ref instanceof InvalidValue) {
            return $ref;
        }

        $view = $which->reader->reaches($ref->mind) ? $this->views->view($ref, $which->reader->minds()) : null;

        return $view ?? new NotFound('memory', $which->memory);
    }
}
