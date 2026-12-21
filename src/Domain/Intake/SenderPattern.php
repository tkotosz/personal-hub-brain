<?php

declare(strict_types=1);

namespace App\Domain\Intake;

use App\Domain\Memory\InvalidValue;

use function Safe\preg_match;

/**
 * Whose mail a filter rule is about: one address (`a@example.com`), or every address at one host
 * (`@example.com`, which covers the hosts below it too: `mail.example.com`). Kept in lower case, compared
 * without regard to case.
 */
final readonly class SenderPattern
{
    /** A host: two labels or more, letters, digits and hyphens. */
    private const string HOST = '/^(?:[\p{L}\p{N}](?:[\p{L}\p{N}-]*[\p{L}\p{N}])?\.)+[\p{L}\p{N}-]{2,}$/u';

    private function __construct(private string $pattern, private bool $address)
    {
    }

    /** An address (a@example.com), or a host written @example.com or example.com. */
    public static function from(string $text, string $field = 'sender'): self|InvalidValue
    {
        $pattern = mb_strtolower(trim($text));
        $problem = new InvalidValue($field, "\"{$text}\" is not an address (a@example.com) or a host (@example.com)");
        if (!mb_check_encoding($pattern, 'UTF-8')) {
            return $problem;
        }
        $at = strrpos($pattern, '@');
        $local = $at === false ? '' : substr($pattern, 0, $at);
        $host = $at === false ? $pattern : substr($pattern, $at + 1);
        if (str_contains($local, '@') || preg_match('/\s/', $local) === 1 || preg_match(self::HOST, $host) !== 1) {
            return $problem;
        }

        return $local === '' ? new self("@{$host}", false) : new self($pattern, true);
    }

    /**
     * Whether the mail of this sender is this pattern's: the address itself, or any address at the
     * host or below it (@example.com covers mail.example.com too).
     */
    public function matches(string $sender): bool
    {
        $sender = mb_strtolower(trim($sender));
        if ($this->address) {
            return $sender === $this->pattern;
        }
        $at = strrpos($sender, '@');
        $host = $at === false ? $sender : substr($sender, $at + 1);
        $mine = substr($this->pattern, 1);

        return $host === $mine || str_ends_with($host, ".{$mine}");
    }

    /** How narrow it is: an address before any host, a longer host (more labels) before a shorter. */
    public function narrowness(): int
    {
        return $this->address ? PHP_INT_MAX : substr_count($this->pattern, '.') + 1;
    }

    public function asString(): string
    {
        return $this->pattern;
    }
}
