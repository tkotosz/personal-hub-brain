<?php

declare(strict_types=1);

namespace App\Domain\Intake;

use App\Domain\Memory\InvalidValue;

use function Safe\preg_match;

/**
 * Whose mail a filter rule is about: one address (`a@example.com`), or every address at one host
 * (`@example.com`, the full host: `mail.example.com` is another host). Kept in lower case, compared
 * without regard to case.
 */
final readonly class SenderPattern
{
    /** A host: two labels or more, letters, digits and hyphens. */
    private const string HOST = '/^(?:[\p{L}\p{N}](?:[\p{L}\p{N}-]*[\p{L}\p{N}])?\.)+[\p{L}\p{N}-]{2,}$/u';

    private function __construct(private string $pattern, private bool $address)
    {
    }

    public static function from(string $text, string $field = 'sender'): self|InvalidValue
    {
        $pattern = mb_strtolower(trim($text));
        $problem = new InvalidValue($field, "\"{$text}\" is not an address (a@example.com) or a host (@example.com)");
        $at = strrpos($pattern, '@');
        if ($at === false || !mb_check_encoding($pattern, 'UTF-8')) {
            return $problem;
        }
        $local = substr($pattern, 0, $at);
        $host = substr($pattern, $at + 1);
        if (str_contains($local, '@') || preg_match('/\s/', $local) === 1 || preg_match(self::HOST, $host) !== 1) {
            return $problem;
        }

        return new self($pattern, $local !== '');
    }

    /** Whether the mail of this sender is this pattern's: the address itself, or any address at the host. */
    public function matches(string $sender): bool
    {
        $sender = mb_strtolower(trim($sender));
        if ($this->address) {
            return $sender === $this->pattern;
        }
        $at = strrpos($sender, '@');

        return $at !== false && substr($sender, $at) === $this->pattern;
    }

    public function asString(): string
    {
        return $this->pattern;
    }
}
