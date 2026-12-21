<?php

declare(strict_types=1);

namespace App\Application\ChangeNote;

use App\Application\ChangeNote\Component\Rewrite;
use App\Application\ChangeNote\Data\NoteChange;
use App\Application\Shared\Component\RecordItem;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** A note is rewritten; nothing is recorded when the text is the same. */
final readonly class ChangeNote
{
    /** @return Pipeline<NoteChange, Recorded, InvalidValue|NotFound|MemoryIsDeleted|ChangedMeanwhile|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NoteChange::class, 'Change a note')
            ->pipe(Rewrite::class)
            ->pipe(RecordItem::class);
    }
}
