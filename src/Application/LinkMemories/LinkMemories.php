<?php

declare(strict_types=1);

namespace App\Application\LinkMemories;

use App\Application\LinkMemories\Component\MakeLink;
use App\Application\LinkMemories\Data\LinkToMake;
use App\Application\LinkMemories\Error\AlreadyLinked;
use App\Application\LinkMemories\Error\LinkToItself;
use App\Application\Shared\Component\RecordLink;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** Two memories are linked, whatever their kinds or minds. */
final readonly class LinkMemories
{
    /** @return Pipeline<LinkToMake, Recorded, InvalidValue|NotFound|MemoryIsDeleted|LinkToItself|AlreadyLinked|ChangedMeanwhile|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(LinkToMake::class, 'Link two memories')
            ->pipe(MakeLink::class)
            ->pipe(RecordLink::class);
    }
}
