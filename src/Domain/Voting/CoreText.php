<?php

declare(strict_types=1);

namespace App\Domain\Voting;

use App\Domain\Memory\Memory;
use App\Domain\Memory\Note;

/**
 * What the core says of a memory: its title, when it applies and its notes, the last two cut when they are
 * long. The whole memory is read by its id.
 */
final readonly class CoreText
{
    public const int LONGEST_WHEN = 200;
    public const int LONGEST_TEXT = 500;

    private function __construct(
        public string $title,
        public ?string $appliesWhen,
        public ?string $text,
        public bool $isCut,
    ) {
    }

    /** @param list<Note> $notes the memory's, oldest first */
    public static function of(Memory $memory, array $notes): self
    {
        $text = $notes === []
            ? null
            : implode("\n\n", array_map(static fn (Note $note): string => $note->text, $notes));
        $when = self::cut($memory->appliesWhen, self::LONGEST_WHEN);
        $cut = self::cut($text, self::LONGEST_TEXT);

        return new self($memory->title, $when, $cut, $when !== $memory->appliesWhen || $cut !== $text);
    }

    /** How much of a conversation it takes, in characters. */
    public function length(): int
    {
        return mb_strlen($this->title . $this->appliesWhen . $this->text);
    }

    private static function cut(?string $text, int $longest): ?string
    {
        return $text === null || mb_strlen($text) <= $longest ? $text : mb_substr($text, 0, $longest - 1) . '…';
    }
}
