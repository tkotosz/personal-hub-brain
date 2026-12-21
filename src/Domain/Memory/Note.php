<?php

declare(strict_types=1);

namespace App\Domain\Memory;

use DateTimeImmutable;

/** A note on a memory: text, who wrote it and when. Kept in the memory's mind. */
final readonly class Note
{
    private function __construct(
        public Mind $mind,
        public Id $id,
        public Id $memoryId,
        public string $text,
        public Maker $madeBy,
        public DateTimeImmutable $writtenAt,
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
        $text = self::text($row['text'] ?? null);
        if ($text instanceof InvalidValue) {
            return $text;
        }
        $madeBy = Row::maker($row, 'made_by');
        if ($madeBy instanceof InvalidValue) {
            return $madeBy;
        }
        $writtenAt = Row::moment($row, 'written_at');
        if ($writtenAt instanceof InvalidValue) {
            return $writtenAt;
        }

        return new self($mind, $id, $memoryId, $text, $madeBy, $writtenAt);
    }

    private static function text(mixed $text): string|InvalidValue
    {
        $text = is_string($text) ? trim($text) : '';

        return $text === '' ? new InvalidValue('text', 'is empty') : $text;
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
            'text' => $this->text,
            'made_by' => $this->madeBy->value,
            'written_at' => Moment::write($this->writtenAt),
        ];
    }
}
