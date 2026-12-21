<?php

declare(strict_types=1);

namespace App\Application\AttachFile;

use App\Application\AttachFile\Component\ReferToFile;
use App\Application\AttachFile\Data\FileToAttach;
use App\Application\Shared\Component\MakeReference;
use App\Application\Shared\Component\RecordItem;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Error\ReferenceTaken;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * A file the caller has uploaded to the hub's files service already is attached to a memory: the
 * memory gets the reference `hub://files/<file id>`, with the file's path, name, media type and
 * size as its small copy. The brain does not call the files service.
 */
final readonly class AttachFile
{
    /** @return Pipeline<FileToAttach, Recorded, InvalidValue|NotFound|MemoryIsDeleted|ReferenceTaken|ChangedMeanwhile|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(FileToAttach::class, 'Attach a file')
            ->pipe(ReferToFile::class)
            ->pipe(MakeReference::class)
            ->pipe(RecordItem::class);
    }
}
