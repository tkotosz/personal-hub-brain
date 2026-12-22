<?php

declare(strict_types=1);

namespace App\Domain\Guidance;

use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\Moment;
use App\Domain\Memory\Row;
use DateTimeImmutable;

/**
 * A memory that guides the agents, or waits to: its role, who asked for it, and the text the owner approved,
 * which alone is in force. Without one it waits for the first approval.
 */
final readonly class Guidance
{
    private function __construct(
        public MemoryRef $memory,
        public Role $role,
        public Maker $askedBy,
        public DateTimeImmutable $askedAt,
        public ?GuidanceText $approved,
        public ?DateTimeImmutable $approvedAt,
    ) {
    }

    public static function asked(MemoryRef $memory, Role $role, Maker $by, DateTimeImmutable $at): self
    {
        return new self($memory, $role, $by, $at, null, null);
    }

    /** The same, with this text in force from now. */
    public function withApproved(GuidanceText $text, DateTimeImmutable $at): self
    {
        return new self($this->memory, $this->role, $this->askedBy, $this->askedAt, $text, $at);
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self|InvalidValue
    {
        $mind = Row::mind($row, 'mind');
        if ($mind instanceof InvalidValue) {
            return $mind;
        }
        $id = Row::id($row, 'memory_id');
        if ($id instanceof InvalidValue) {
            return $id;
        }
        $role = Role::tryFrom(is_string($row['role'] ?? null) ? $row['role'] : '');
        if ($role === null) {
            return new InvalidValue('role', 'is not a role: rule or skill');
        }
        $askedBy = Row::maker($row, 'asked_by');
        if ($askedBy instanceof InvalidValue) {
            return $askedBy;
        }
        $askedAt = Row::moment($row, 'asked_at');
        if ($askedAt instanceof InvalidValue) {
            return $askedAt;
        }
        $approvedAt = Row::optionalMoment($row, 'approved_at');
        if ($approvedAt instanceof InvalidValue) {
            return $approvedAt;
        }
        $copy = ($row['approved'] ?? null) === null ? null : Row::object($row, 'approved');
        if ($copy instanceof InvalidValue) {
            return $copy;
        }
        $approved = $copy === null ? null : GuidanceText::fromRow($copy);

        return $approved instanceof InvalidValue
            ? $approved
            : new self(new MemoryRef($mind, $id), $role, $askedBy, $askedAt, $approved, $approvedAt);
    }

    /** @return array<string, mixed> */
    public function toRow(): array
    {
        return [
            'mind' => $this->memory->mind->value,
            'memory_id' => $this->memory->id->asString(),
            'role' => $this->role->value,
            'asked_by' => $this->askedBy->value,
            'asked_at' => Moment::write($this->askedAt),
            'approved' => $this->approved?->toRow(),
            'approved_at' => $this->approvedAt === null ? null : Moment::write($this->approvedAt),
        ];
    }
}
