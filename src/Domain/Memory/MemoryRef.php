<?php

declare(strict_types=1);

namespace App\Domain\Memory;

/** Which memory: its mind and its id, written `owner/<id>`. */
final readonly class MemoryRef
{
    public function __construct(public Mind $mind, public Id $id)
    {
    }

    public static function from(string $ref, string $field = 'memory'): self|InvalidValue
    {
        $parts = explode('/', $ref);
        $mind = Mind::tryFrom($parts[0]);
        if (count($parts) !== 2 || $mind === null) {
            return new InvalidValue($field, 'is not a memory: mind/id, as owner/<id>');
        }
        $id = Id::from($parts[1], $field);

        return $id instanceof Id ? new self($mind, $id) : $id;
    }

    public function asString(): string
    {
        return $this->mind->value . '/' . $this->id->asString();
    }

    public function equals(self $other): bool
    {
        return $this->mind === $other->mind && $this->id->equals($other->id);
    }
}
