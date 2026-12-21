<?php

declare(strict_types=1);

namespace App\Application\MarkReference;

use App\Application\MarkReference\Component\Mark;
use App\Application\MarkReference\Data\ReferenceMark;
use App\Application\Shared\Component\RecordItem;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** A reference is marked gone (deleted at its service) or broken (no longer opens). */
final readonly class MarkReference
{
    /** @return Pipeline<ReferenceMark, Recorded, InvalidValue|NotFound|MemoryIsDeleted|ChangedMeanwhile|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ReferenceMark::class, 'Mark a reference')
            ->pipe(Mark::class)
            ->pipe(RecordItem::class);
    }
}
