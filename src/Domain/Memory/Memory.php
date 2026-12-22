<?php

declare(strict_types=1);

namespace App\Domain\Memory;

use DateTimeImmutable;

/**
 * One memory: what it is (kind, title, properties), why and when it applies when it guides
 * behavior, where it came from, when and where it happened and was recorded, and who made it.
 * Deleted memories are kept, marked with when (`deletedAt`), so they can be restored. Made from a
 * row and written back as one: the row is what the change log keeps.
 */
final readonly class Memory
{
    public const int LONGEST_TITLE = 500;

    /** @param array<string, mixed> $properties */
    private function __construct(
        public MemoryRef $ref,
        public Kind $kind,
        public string $title,
        public ?string $why,
        public ?string $appliesWhen,
        public Origin $origin,
        public ?TimeSpan $happenedAt,
        public ?MemoryRef $happenedIn,
        public ?Shape $happenedShape,
        public DateTimeImmutable $recordedAt,
        public ?MemoryRef $recordedIn,
        public ?Shape $recordedShape,
        public array $properties,
        public Maker $madeBy,
        public ?DateTimeImmutable $deletedAt,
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
        $kindName = is_string($row['kind'] ?? null) ? $row['kind'] : '';
        $kind = Kind::tryFrom($kindName) ?? Kind::refused($kindName);
        if ($kind instanceof InvalidValue) {
            return $kind;
        }
        $title = self::title($row['title'] ?? null);
        if ($title instanceof InvalidValue) {
            return $title;
        }
        $why = Row::optionalText($row, 'why');
        if ($why instanceof InvalidValue) {
            return $why;
        }
        $appliesWhen = Row::optionalText($row, 'applies_when');
        if ($appliesWhen instanceof InvalidValue) {
            return $appliesWhen;
        }
        $originText = Row::text($row, 'origin');
        if ($originText instanceof InvalidValue) {
            return $originText;
        }
        $originMemory = Row::memory($row, 'origin');
        if ($originMemory instanceof InvalidValue) {
            return $originMemory;
        }
        $evidence = Row::optionalText($row, 'evidence');
        if ($evidence instanceof InvalidValue) {
            return $evidence;
        }
        $origin = Origin::of($originText, $originMemory, $evidence);
        if ($origin instanceof InvalidValue) {
            return $origin;
        }
        $happenedFrom = Row::optionalMoment($row, 'happened_from');
        if ($happenedFrom instanceof InvalidValue) {
            return $happenedFrom;
        }
        $happenedTo = Row::optionalMoment($row, 'happened_to');
        if ($happenedTo instanceof InvalidValue) {
            return $happenedTo;
        }
        $happenedAt = self::span($happenedFrom, $happenedTo);
        if ($happenedAt instanceof InvalidValue) {
            return $happenedAt;
        }
        $happenedIn = Row::memory($row, 'happened_in');
        if ($happenedIn instanceof InvalidValue) {
            return $happenedIn;
        }
        $happenedShape = Row::optionalShape($row, 'happened_shape');
        if ($happenedShape instanceof InvalidValue) {
            return $happenedShape;
        }
        $recordedAt = Row::moment($row, 'recorded_at');
        if ($recordedAt instanceof InvalidValue) {
            return $recordedAt;
        }
        $recordedIn = Row::memory($row, 'recorded_in');
        if ($recordedIn instanceof InvalidValue) {
            return $recordedIn;
        }
        $recordedShape = Row::optionalShape($row, 'recorded_shape');
        if ($recordedShape instanceof InvalidValue) {
            return $recordedShape;
        }
        $properties = Row::object($row, 'properties');
        if ($properties instanceof InvalidValue) {
            return $properties;
        }
        $problem = $kind->propertiesProblem($properties);
        if ($problem !== null) {
            return $problem;
        }
        $madeBy = Row::maker($row, 'made_by');
        if ($madeBy instanceof InvalidValue) {
            return $madeBy;
        }
        $deletedAt = Row::optionalMoment($row, 'deleted_at');
        if ($deletedAt instanceof InvalidValue) {
            return $deletedAt;
        }

        return new self(
            new MemoryRef($mind, $id),
            $kind,
            $title,
            self::filled($why),
            self::filled($appliesWhen),
            $origin,
            $happenedAt,
            $happenedIn,
            $happenedShape,
            $recordedAt,
            $recordedIn,
            $recordedShape,
            $properties,
            $madeBy,
            $deletedAt,
        );
    }

    /** @return array<string, mixed> the row, as the change log keeps it */
    public function toRow(): array
    {
        return [
            'mind' => $this->ref->mind->value,
            'id' => $this->ref->id->asString(),
            'kind' => $this->kind->value,
            'title' => $this->title,
            'why' => $this->why,
            'applies_when' => $this->appliesWhen,
            'origin' => $this->origin->text,
            ...Row::memoryColumns('origin', $this->origin->memory),
            'evidence' => $this->origin->evidence,
            'happened_from' => $this->happenedAt === null ? null : Moment::write($this->happenedAt->from),
            'happened_to' => $this->happenedAt === null ? null : Moment::write($this->happenedAt->to),
            ...Row::memoryColumns('happened_in', $this->happenedIn),
            'happened_shape' => $this->happenedShape?->asGeoJson(),
            'recorded_at' => Moment::write($this->recordedAt),
            ...Row::memoryColumns('recorded_in', $this->recordedIn),
            'recorded_shape' => $this->recordedShape?->asGeoJson(),
            'properties' => $this->properties,
            'made_by' => $this->madeBy->value,
            'deleted_at' => $this->deletedAt === null ? null : Moment::write($this->deletedAt),
        ];
    }

    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }

    /** The memories this one points at: its origin, where it happened, where it was recorded. */
    public function pointsAt(MemoryRef $other): bool
    {
        foreach ([$this->origin->memory, $this->happenedIn, $this->recordedIn] as $memory) {
            if ($memory !== null && $memory->equals($other)) {
                return true;
            }
        }

        return false;
    }

    /**
     * It without what it points at in other minds than these.
     *
     * @param non-empty-list<Mind> $minds
     */
    public function pointingInto(array $minds): self
    {
        $within = static fn (?MemoryRef $memory): ?MemoryRef
            => $memory !== null && in_array($memory->mind, $minds, true) ? $memory : null;

        return new self(
            $this->ref,
            $this->kind,
            $this->title,
            $this->why,
            $this->appliesWhen,
            $this->origin->cameFrom($within($this->origin->memory)),
            $this->happenedAt,
            $within($this->happenedIn),
            $this->happenedShape,
            $this->recordedAt,
            $within($this->recordedIn),
            $this->recordedShape,
            $this->properties,
            $this->madeBy,
            $this->deletedAt,
        );
    }

    private static function title(mixed $title): string|InvalidValue
    {
        $title = is_string($title) ? trim($title) : '';
        if ($title === '') {
            return new InvalidValue('title', 'is empty');
        }
        if (mb_strlen($title) > self::LONGEST_TITLE) {
            return new InvalidValue('title', 'is longer than ' . self::LONGEST_TITLE . ' characters');
        }

        return $title;
    }

    private static function span(?DateTimeImmutable $from, ?DateTimeImmutable $to): TimeSpan|InvalidValue|null
    {
        if ($from === null && $to === null) {
            return null;
        }
        if ($from === null) {
            return new InvalidValue('happened_from', 'is empty while happened_to is set: give both, or one moment');
        }
        if ($to === null) {
            return new InvalidValue('happened_to', 'is empty while happened_from is set: give both, or one moment');
        }

        return TimeSpan::between($from, $to);
    }

    private static function filled(?string $text): ?string
    {
        return $text === null || trim($text) === '' ? null : trim($text);
    }
}
