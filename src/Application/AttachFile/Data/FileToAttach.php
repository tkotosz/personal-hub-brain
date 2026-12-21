<?php

declare(strict_types=1);

namespace App\Application\AttachFile\Data;

use App\Application\Shared\Data\By;

/**
 * A file of the hub's files service, uploaded there already, to attach to a memory (`owner/<id>`):
 * its id, its path in the files service, its name, and its media type and size when known.
 */
final readonly class FileToAttach
{
    public function __construct(
        public By $by,
        public string $memory,
        public string $fileId,
        public string $path,
        public string $name,
        public ?string $mediaType = null,
        public ?int $size = null,
    ) {
    }
}
