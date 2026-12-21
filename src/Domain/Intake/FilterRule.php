<?php

declare(strict_types=1);

namespace App\Domain\Intake;

use App\Domain\Memory\Id;
use App\Domain\Memory\Kind;

/**
 * One of the owner's rules for what a service's proposals of a kind become when no memory holds
 * their record yet: kept or forgotten, with the reason shown with every decision it makes. A mail
 * rule narrows it by sender and by a part of the subject. Personal data: never in the code.
 */
final readonly class FilterRule
{
    public function __construct(
        public Id $id,
        public string $service,
        public Kind $kind,
        public ?SenderPattern $sender,
        public ?string $subject,
        public bool $keep,
        public string $reason,
    ) {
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
