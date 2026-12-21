<?php

declare(strict_types=1);

namespace App\Domain\Memory;

/**
 * A file of the hub's files service as a memory refers to it: its id (a UUID), its path in the
 * files service (names joined by `/`), its name, and optionally its media type and size. Its
 * address is `hub://files/<id>`; the rest is the small copy kept with the reference.
 */
final readonly class HubFile
{
    /** The longest path the files service keeps, in bytes. */
    public const int MAX_PATH_BYTES = 1024;

    private function __construct(
        public Id $id,
        public string $path,
        public string $name,
        public ?string $mediaType,
        public ?int $size,
    ) {
    }

    public static function from(
        string $id,
        string $path,
        string $name,
        ?string $mediaType = null,
        ?int $size = null,
    ): self|InvalidValue {
        $fileId = Id::from($id, 'file_id');
        if ($fileId instanceof InvalidValue) {
            return $fileId;
        }
        if (!self::isPath($path)) {
            return new InvalidValue(
                'path',
                'is not a path: names joined by /, none empty, none . or .., at most '
                . self::MAX_PATH_BYTES . ' bytes, as brain/note/<memory id>/policy.pdf',
            );
        }
        if (trim($name) === '') {
            return new InvalidValue('name', 'is empty');
        }
        if ($mediaType !== null && trim($mediaType) === '') {
            return new InvalidValue('media_type', 'is empty: leave it out when it is not known');
        }
        if ($size !== null && $size < 0) {
            return new InvalidValue('size', 'is negative');
        }

        return new self($fileId, $path, $name, $mediaType, $size);
    }

    /** The reference's address. */
    public function address(): string
    {
        return 'hub://files/' . $this->id->asString();
    }

    /** @return array{path: string, name: string, mediaType: ?string, size: ?int} */
    public function smallCopy(): array
    {
        return ['path' => $this->path, 'name' => $this->name, 'mediaType' => $this->mediaType, 'size' => $this->size];
    }

    private static function isPath(string $path): bool
    {
        if ($path === '' || strlen($path) > self::MAX_PATH_BYTES) {
            return false;
        }
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        return true;
    }
}
