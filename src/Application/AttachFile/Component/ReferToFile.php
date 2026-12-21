<?php

declare(strict_types=1);

namespace App\Application\AttachFile\Component;

use App\Application\AttachFile\Data\FileToAttach;
use App\Application\Shared\Data\ReferenceToAdd;
use App\Domain\Memory\HubFile;
use App\Domain\Memory\InvalidValue;

/** The reference to add for a file: its address `hub://files/<id>`, with the small copy of what recall needs. */
final readonly class ReferToFile
{
    public function __invoke(FileToAttach $attach): ReferenceToAdd|InvalidValue
    {
        $file = HubFile::from($attach->fileId, $attach->path, $attach->name, $attach->mediaType, $attach->size);
        if ($file instanceof InvalidValue) {
            return $file;
        }

        return new ReferenceToAdd($attach->by, $attach->memory, $file->address(), $file->smallCopy());
    }
}
