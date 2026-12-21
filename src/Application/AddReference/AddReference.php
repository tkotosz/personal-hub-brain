<?php

declare(strict_types=1);

namespace App\Application\AddReference;

use App\Application\Shared\Component\MakeReference;
use App\Application\Shared\Component\RecordItem;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Data\ReferenceToAdd;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Error\ReferenceTaken;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** A reference to where its data lives is added to a memory. */
final readonly class AddReference
{
    /** @return Pipeline<ReferenceToAdd, Recorded, InvalidValue|NotFound|MemoryIsDeleted|ReferenceTaken|ChangedMeanwhile|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ReferenceToAdd::class, 'Add a reference')
            ->pipe(MakeReference::class)
            ->pipe(RecordItem::class);
    }
}
