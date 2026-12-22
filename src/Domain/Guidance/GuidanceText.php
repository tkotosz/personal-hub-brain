<?php

declare(strict_types=1);

namespace App\Domain\Guidance;

use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Memory;
use App\Domain\Memory\Note;
use App\Domain\Memory\Row;

use function Safe\json_encode;

/**
 * What a memory that guides the agents says: its name (the memory's title), when it applies, why, and the
 * text (its notes, oldest first). Read from the memory as it is now, or from the copy kept when the owner
 * approved it.
 */
final readonly class GuidanceText
{
    public const int LONGEST_NAME = 100;
    public const int LONGEST_FIELD = 1_000;
    public const int LONGEST_RULE = 2_000;
    public const int LONGEST_SKILL = 30_000;

    private function __construct(
        public string $name,
        public ?string $appliesWhen,
        public ?string $why,
        public ?string $text,
    ) {
    }

    /** @param list<Note> $notes the memory's, oldest first */
    public static function ofMemory(Memory $memory, array $notes): self
    {
        $texts = array_map(static fn (Note $note): string => $note->text, $notes);

        return new self(
            $memory->title,
            $memory->appliesWhen,
            $memory->why,
            $texts === [] ? null : implode("\n\n", $texts),
        );
    }

    /** @param array<string, mixed> $row the copy kept, as `toRow()` wrote it */
    public static function fromRow(array $row): self|InvalidValue
    {
        $name = Row::text($row, 'name');
        if ($name instanceof InvalidValue) {
            return $name;
        }
        $appliesWhen = Row::optionalText($row, 'applies_when');
        if ($appliesWhen instanceof InvalidValue) {
            return $appliesWhen;
        }
        $why = Row::optionalText($row, 'why');
        if ($why instanceof InvalidValue) {
            return $why;
        }
        $text = Row::optionalText($row, 'text');

        return $text instanceof InvalidValue ? $text : new self($name, $appliesWhen, $why, $text);
    }

    /** @return array{name: string, applies_when: ?string, why: ?string, text: ?string} */
    public function toRow(): array
    {
        return [
            'name' => $this->name,
            'applies_when' => $this->appliesWhen,
            'why' => $this->why,
            'text' => $this->text,
        ];
    }

    /** Names exactly this text: an approval gives the one the owner read. */
    public function digest(): string
    {
        return hash('sha256', json_encode($this->toRow()));
    }

    /** How much of a conversation it takes, in characters. */
    public function length(): int
    {
        return mb_strlen($this->name . $this->appliesWhen . $this->why . $this->text);
    }

    /** What keeps it from guiding in this role: a skill says when it is used and how; none may be too long. */
    public function problemAs(Role $role): ?InvalidValue
    {
        return match (true) {
            mb_strlen($this->name) > self::LONGEST_NAME => self::tooLong('name', self::LONGEST_NAME),
            mb_strlen($this->appliesWhen ?? '') > self::LONGEST_FIELD
                => self::tooLong('applies_when', self::LONGEST_FIELD),
            mb_strlen($this->why ?? '') > self::LONGEST_FIELD => self::tooLong('why', self::LONGEST_FIELD),
            mb_strlen($this->text ?? '') > $role->longestText() => self::tooLong('text', $role->longestText()),
            $role === Role::Skill && $this->appliesWhen === null
                => new InvalidValue('applies_when', 'is needed: a skill says when it is used'),
            $role === Role::Skill && $this->text === null
                => new InvalidValue('text', 'is needed: a skill says how the work is done'),
            default => null,
        };
    }

    private static function tooLong(string $field, int $longest): InvalidValue
    {
        return new InvalidValue($field, "is longer than {$longest} characters");
    }
}
