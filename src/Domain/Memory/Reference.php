<?php

declare(strict_types=1);

namespace App\Domain\Memory;

use DateTimeImmutable;

/**
 * Where a memory's data lives: an address that stays the same while the record's title, path or
 * URL changes (`hub://activities/123`, a hub record by its service and id, with the record's type
 * where the service has several; `hub://files/<id>`, a file of the hub's files service; or a web
 * address), and a small copy of what recall needs. Marked gone when the record is no longer there,
 * broken when it no longer opens. An address belongs to one memory at most. Kept in the memory's
 * mind.
 */
final readonly class Reference
{
    /** @param array<string, mixed> $smallCopy */
    private function __construct(
        public Mind $mind,
        public Id $id,
        public Id $memoryId,
        public string $address,
        public array $smallCopy,
        public ?DateTimeImmutable $goneAt,
        public ?DateTimeImmutable $brokenAt,
        public Maker $madeBy,
        public DateTimeImmutable $addedAt,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self|InvalidValue
    {
        $mind = Row::mind($row, 'mind');
        if ($mind instanceof InvalidValue) {
            return $mind;
        }
        $id = Row::id($row, 'id');
        if ($id instanceof InvalidValue) {
            return $id;
        }
        $memoryId = Row::id($row, 'memory_id');
        if ($memoryId instanceof InvalidValue) {
            return $memoryId;
        }
        $address = self::address($row['address'] ?? null);
        if ($address instanceof InvalidValue) {
            return $address;
        }
        $smallCopy = Row::object($row, 'small_copy');
        if ($smallCopy instanceof InvalidValue) {
            return $smallCopy;
        }
        $goneAt = Row::optionalMoment($row, 'gone_at');
        if ($goneAt instanceof InvalidValue) {
            return $goneAt;
        }
        $brokenAt = Row::optionalMoment($row, 'broken_at');
        if ($brokenAt instanceof InvalidValue) {
            return $brokenAt;
        }
        $madeBy = Row::maker($row, 'made_by');
        if ($madeBy instanceof InvalidValue) {
            return $madeBy;
        }
        $addedAt = Row::moment($row, 'added_at');
        if ($addedAt instanceof InvalidValue) {
            return $addedAt;
        }

        return new self($mind, $id, $memoryId, $address, $smallCopy, $goneAt, $brokenAt, $madeBy, $addedAt);
    }

    /** An address: a scheme (letters first, then letters, digits, `+`, `-` or `.`), a colon, the rest; no spaces. */
    private static function address(mixed $address): string|InvalidValue
    {
        $address = is_string($address) ? trim($address) : '';
        $colon = strpos($address, ':');
        $scheme = $colon === false ? '' : substr($address, 0, $colon);
        $valid = $scheme !== ''
            && ctype_alpha($scheme[0])
            && strspn($scheme, 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789+-.') === strlen($scheme)
            && strlen($address) > $colon + 1
            && strpbrk($address, " \t\r\n") === false;

        return $valid
            ? $address
            : new InvalidValue('address', 'is not an address: scheme:rest, as hub://activities/123');
    }

    /** Whether it is a record of this hub service: its address starts `hub://<service>/`. */
    public function isOf(string $service): bool
    {
        return str_starts_with($this->address, "hub://{$service}/");
    }

    public function memory(): MemoryRef
    {
        return new MemoryRef($this->mind, $this->memoryId);
    }

    /** @return array<string, mixed> */
    public function toRow(): array
    {
        return [
            'mind' => $this->mind->value,
            'id' => $this->id->asString(),
            'memory_id' => $this->memoryId->asString(),
            'address' => $this->address,
            'small_copy' => $this->smallCopy,
            'gone_at' => $this->goneAt === null ? null : Moment::write($this->goneAt),
            'broken_at' => $this->brokenAt === null ? null : Moment::write($this->brokenAt),
            'made_by' => $this->madeBy->value,
            'added_at' => Moment::write($this->addedAt),
        ];
    }
}
