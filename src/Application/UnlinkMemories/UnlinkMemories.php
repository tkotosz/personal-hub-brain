<?php

declare(strict_types=1);

namespace App\Application\UnlinkMemories;

use App\Application\Shared\Component\RecordLink;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Error\NotFound;
use App\Application\UnlinkMemories\Component\Remove;
use App\Application\UnlinkMemories\Data\LinkToRemove;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** A link is removed: the memories at its ends stay. */
final readonly class UnlinkMemories
{
    /** @return Pipeline<LinkToRemove, Recorded, InvalidValue|NotFound|ChangedMeanwhile|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(LinkToRemove::class, 'Unlink two memories')
            ->pipe(Remove::class)
            ->pipe(RecordLink::class);
    }
}
