<?php

declare(strict_types=1);

namespace App\Domain\Memory;

/** The id of a memory, note, reference, alias, link or action: a UUID, in lower case. */
final readonly class Id
{
    private function __construct(private string $id)
    {
    }

    public static function from(string $id, string $field = 'id'): self|InvalidValue
    {
        $id = strtolower($id);
        $parts = explode('-', $id);
        $lengths = array_map(strlen(...), $parts);
        if ($lengths !== [8, 4, 4, 4, 12] || !ctype_xdigit(implode('', $parts))) {
            return new InvalidValue($field, 'is not a UUID');
        }

        return new self($id);
    }

    public function asString(): string
    {
        return $this->id;
    }

    public function equals(self $other): bool
    {
        return $this->id === $other->id;
    }
}
