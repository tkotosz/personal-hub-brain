<?php

declare(strict_types=1);

namespace App\Application\RemoveReference;

use App\Application\RemoveReference\Component\Remove;
use App\Application\RemoveReference\Data\ReferenceToRemove;
use App\Application\RemoveReference\Error\LeadingReference;
use App\Application\Shared\Component\RecordItem;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** A reference is removed; the result names the memory it was on. */
final readonly class RemoveReference
{
    /** @return Pipeline<ReferenceToRemove, Recorded, InvalidValue|NotFound|MemoryIsDeleted|LeadingReference|ChangedMeanwhile|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ReferenceToRemove::class, 'Remove a reference')
            ->pipe(Remove::class)
            ->pipe(RecordItem::class);
    }
}
