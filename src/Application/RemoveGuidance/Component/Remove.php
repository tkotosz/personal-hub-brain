<?php

declare(strict_types=1);

namespace App\Application\RemoveGuidance\Component;

use App\Application\RemoveGuidance\Data\GuidanceRemoved;
use App\Application\RemoveGuidance\Data\GuidanceToRemove;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Error\OnlyTheOwner;
use App\Domain\Guidance\GuidanceBook;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryRef;
use RuntimeException;

/** What was in force, or waited, taken out; the memory stays. */
final readonly class Remove
{
    public function __construct(private GuidanceBook $book)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(GuidanceToRemove $remove): GuidanceRemoved|OnlyTheOwner|InvalidValue|NotFound
    {
        if ($remove->by->maker !== Maker::Owner) {
            return new OnlyTheOwner();
        }
        $memory = MemoryRef::from($remove->memory);
        if ($memory instanceof InvalidValue) {
            return $memory;
        }
        if ($this->book->of($memory) === null) {
            return new NotFound('guidance', $remove->memory);
        }
        $this->book->remove($memory);

        return new GuidanceRemoved($memory);
    }
}
