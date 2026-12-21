<?php

declare(strict_types=1);

namespace App\Domain\Intake;

use App\Domain\Memory\Id;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Mind;
use App\Domain\Memory\Moment;
use App\Domain\Memory\Row;
use DateTimeImmutable;

use function Safe\preg_match;

/**
 * One of the owner's rules for what a service's proposals of a kind become when no memory holds
 * their record yet: kept or forgotten, with the reason shown with every decision it makes. A mail
 * rule narrows it by sender and by a part of the subject. Kept in the change log (the owner's mind),
 * made by someone at a moment. Personal data: never in the code.
 */
final readonly class FilterRule
{
    /** The longest subject part and reason. */
    public const int LONGEST = 200;

    public function __construct(
        public Id $id,
        public string $service,
        public Kind $kind,
        public ?SenderPattern $sender,
        public ?string $subject,
        public bool $keep,
        public string $reason,
        public Maker $madeBy,
        public DateTimeImmutable $madeAt,
    ) {
    }

    /**
     * A rule as the change log keeps it, every column checked: a service named in lower case, a
     * kind, a sender pattern, a subject part and a reason that are not empty and at most 200
     * characters, and, for mail, a sender or a subject.
     *
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self|InvalidValue
    {
        $mind = Row::mind($row, 'mind');
        if ($mind instanceof InvalidValue) {
            return $mind;
        }
        if ($mind !== Mind::Owner) {
            return new InvalidValue('mind', 'is not the owner: only the owner has filter rules');
        }
        $id = Row::id($row, 'id');
        if ($id instanceof InvalidValue) {
            return $id;
        }
        $service = Row::text($row, 'service');
        if ($service instanceof InvalidValue) {
            return $service;
        }
        if (preg_match('/^[a-z0-9-]+$/', $service) !== 1) {
            return new InvalidValue('service', 'is not the name of a hub service: lowercase letters, digits and -');
        }
        $name = Row::text($row, 'kind');
        if ($name instanceof InvalidValue) {
            return $name;
        }
        $kind = Kind::tryFrom($name);
        if ($kind === null) {
            return Kind::refused($name);
        }
        $sender = Row::optionalText($row, 'sender');
        if ($sender instanceof InvalidValue) {
            return $sender;
        }
        $pattern = $sender === null ? null : SenderPattern::from($sender);
        if ($pattern instanceof InvalidValue) {
            return $pattern;
        }
        $subject = Row::optionalText($row, 'subject');
        if ($subject instanceof InvalidValue) {
            return $subject;
        }
        $part = $subject === null ? null : self::trimmed($subject, 'subject');
        if ($part instanceof InvalidValue) {
            return $part;
        }
        $keep = $row['keep'] ?? null;
        if (!is_bool($keep)) {
            return new InvalidValue('keep', 'is not true or false');
        }
        $reason = Row::text($row, 'reason');
        if ($reason instanceof InvalidValue) {
            return $reason;
        }
        $why = self::trimmed($reason, 'reason');
        if ($why instanceof InvalidValue) {
            return $why;
        }
        $madeBy = Row::maker($row, 'made_by');
        if ($madeBy instanceof InvalidValue) {
            return $madeBy;
        }
        $madeAt = Row::moment($row, 'made_at');
        if ($madeAt instanceof InvalidValue) {
            return $madeAt;
        }
        if ($kind === Kind::Mail && $pattern === null && $part === null) {
            return new InvalidValue('sender', 'or subject is needed: a mail rule narrows by one of them at least');
        }

        return new self($id, $service, $kind, $pattern, $part, $keep, $why, $madeBy, $madeAt);
    }

    /** @return array<string, mixed> */
    public function toRow(): array
    {
        return [
            'mind' => Mind::Owner->value,
            'id' => $this->id->asString(),
            'service' => $this->service,
            'kind' => $this->kind->value,
            'sender' => $this->sender?->asString(),
            'subject' => $this->subject,
            'keep' => $this->keep,
            'reason' => $this->reason,
            'made_by' => $this->madeBy->value,
            'made_at' => Moment::write($this->madeAt),
        ];
    }

    /**
     * Whether it is the same rule as another: the same service, kind, sender and subject (any
     * case), whatever the decision, the reason or who made it. A store keeps one rule of each.
     */
    public function isSameAs(self $other): bool
    {
        return $this->service === $other->service
            && $this->kind === $other->kind
            && $this->sender?->asString() === $other->sender?->asString()
            && mb_strtolower($this->subject ?? '') === mb_strtolower($other->subject ?? '');
    }

    /** What the rule does, in words: `keep mail from ada@example.com with "Receipt" in the subject`. */
    public function describe(): string
    {
        return ($this->keep ? 'keep' : 'forget') . " {$this->kind->value} "
            . ($this->sender === null ? "proposed by {$this->service}" : "from {$this->sender->asString()}")
            . ($this->subject === null ? '' : " with \"{$this->subject}\" in the subject");
    }

    /** A text trimmed; refused when it is empty or too long. */
    private static function trimmed(string $text, string $field): string|InvalidValue
    {
        $text = trim($text);
        if ($text === '') {
            return new InvalidValue($field, 'is empty');
        }

        return mb_strlen($text) > self::LONGEST
            ? new InvalidValue($field, 'is longer than ' . self::LONGEST . ' characters')
            : $text;
    }

    /**
     * Whether the rule decides this candidate: the same service and kind, and, where the rule
     * names them, the sender, and a part of the subject (any case; the small copy's subject, else
     * the title).
     */
    public function appliesTo(Candidate $candidate): bool
    {
        $message = $candidate->message;
        if ($candidate->service !== $this->service || $message->kind !== $this->kind) {
            return false;
        }
        if ($this->sender !== null) {
            $sender = $message->sender();
            if ($sender === null || !$this->sender->matches($sender)) {
                return false;
            }
        }
        if ($this->subject !== null) {
            $subject = $message->smallCopy['subject'] ?? null;

            return mb_stripos(is_string($subject) ? $subject : $message->title, $this->subject) !== false;
        }

        return true;
    }

    /**
     * How narrow it is, to choose among the rules that apply: one with a subject before one
     * without, then the narrower sender, then the longer subject.
     *
     * @return array{int, int, int}
     */
    public function narrowness(): array
    {
        return [
            $this->subject === null ? 0 : 1,
            $this->sender?->narrowness() ?? 0,
            mb_strlen($this->subject ?? ''),
        ];
    }
}
