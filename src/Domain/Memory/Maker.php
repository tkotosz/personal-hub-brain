<?php

declare(strict_types=1);

namespace App\Domain\Memory;

/**
 * Whose hand made a memory, a link or a change: the owner's, an agent's (Claude's, ChatGPT's,
 * Gemini's or Muse's, whatever program it works in), an automation's (a rule of the automations
 * service calling the brain) or the brain's own.
 *
 * An agent has a mind of its own. It reads and changes that one and the owner's; another agent's
 * is to it as if it did not exist. Everybody else reaches every mind.
 */
enum Maker: string
{
    case Owner = 'owner';
    case Claude = 'claude';
    case ChatGpt = 'chatgpt';
    case Gemini = 'gemini';
    case Muse = 'muse';
    case Automations = 'automations';
    case System = 'system';

    /** The agent whose own mind this is; null for the owner's. */
    public static function agentOf(Mind $mind): ?self
    {
        return array_find(self::cases(), static fn (self $maker): bool => $maker->ownMind() === $mind);
    }

    /** An agent's own mind; null for who is not an agent. */
    public function ownMind(): ?Mind
    {
        return match ($this) {
            self::Claude => Mind::Claude,
            self::ChatGpt => Mind::ChatGpt,
            self::Gemini => Mind::Gemini,
            self::Muse => Mind::Muse,
            self::Owner, self::Automations, self::System => null,
        };
    }

    public function isAgent(): bool
    {
        return $this->ownMind() !== null;
    }

    /** @return non-empty-list<Mind> the minds it reads and changes, the owner's first */
    public function minds(): array
    {
        $own = $this->ownMind();

        return $own === null ? Mind::cases() : [Mind::Owner, $own];
    }

    public function reaches(Mind $mind): bool
    {
        return in_array($mind, $this->minds(), true);
    }
}
