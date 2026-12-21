<?php

declare(strict_types=1);

namespace App\Application\RemoveNote;

use App\Application\RemoveNote\Component\Remove;
use App\Application\RemoveNote\Data\NoteToRemove;
use App\Application\Shared\Component\RecordItem;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** A note is removed. */
final readonly class RemoveNote
{
    /** @return Pipeline<NoteToRemove, Recorded, InvalidValue|NotFound|MemoryIsDeleted|ChangedMeanwhile|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NoteToRemove::class, 'Remove a note')
            ->pipe(Remove::class)
            ->pipe(RecordItem::class);
    }
}
