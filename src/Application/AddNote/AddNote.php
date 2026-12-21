<?php

declare(strict_types=1);

namespace App\Application\AddNote;

use App\Application\AddNote\Component\MakeNote;
use App\Application\AddNote\Data\NoteToAdd;
use App\Application\Shared\Component\RecordItem;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** A note is added to a memory. */
final readonly class AddNote
{
    /** @return Pipeline<NoteToAdd, Recorded, InvalidValue|NotFound|MemoryIsDeleted|ChangedMeanwhile|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NoteToAdd::class, 'Add a note')
            ->pipe(MakeNote::class)
            ->pipe(RecordItem::class);
    }
}
