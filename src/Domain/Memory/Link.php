<?php

declare(strict_types=1);

namespace App\Domain\Memory;

use DateTimeImmutable;

/**
 * A link from one memory to another, possibly in the other mind: its type, whether it is
 * confirmed or only proposed, who made it and when. Kept in the mind of the memory it starts from.
 */
final readonly class Link
{
    private function __construct(
        public Mind $mind,
        public Id $id,
        public MemoryRef $from,
        public MemoryRef $to,
        public LinkType $type,
        public LinkStatus $status,
        public Maker $madeBy,
        public DateTimeImmutable $madeAt,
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
        $fromId = Row::id($row, 'from_id');
        if ($fromId instanceof InvalidValue) {
            return $fromId;
        }
        $to = Row::memory($row, 'to') ?? new InvalidValue('to_id', 'is missing');
        if ($to instanceof InvalidValue) {
            return $to;
        }
        $typeName = is_string($row['type'] ?? null) ? $row['type'] : '';
        $type = LinkType::tryFrom($typeName) ?? new InvalidValue(
            'type',
            "\"{$typeName}\" is not a link type: " . implode(', ', array_column(LinkType::cases(), 'value')),
        );
        if ($type instanceof InvalidValue) {
            return $type;
        }
        $status = LinkStatus::tryFrom(is_string($row['status'] ?? null) ? $row['status'] : '')
            ?? new InvalidValue('status', 'is not confirmed or proposed');
        if ($status instanceof InvalidValue) {
            return $status;
        }
        $madeBy = Row::maker($row, 'made_by');
        if ($madeBy instanceof InvalidValue) {
            return $madeBy;
        }
        $madeAt = Row::moment($row, 'made_at');
        if ($madeAt instanceof InvalidValue) {
            return $madeAt;
        }

        return new self($mind, $id, new MemoryRef($mind, $fromId), $to, $type, $status, $madeBy, $madeAt);
    }

    /** @return array<string, mixed> */
    public function toRow(): array
    {
        return [
            'mind' => $this->mind->value,
            'id' => $this->id->asString(),
            'from_id' => $this->from->id->asString(),
            ...Row::memoryColumns('to', $this->to),
            'type' => $this->type->value,
            'status' => $this->status->value,
            'made_by' => $this->madeBy->value,
            'made_at' => Moment::write($this->madeAt),
        ];
    }
}
