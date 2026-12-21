<?php

declare(strict_types=1);

namespace App\Domain\Memory;

/** Which note, reference, alias or link: its mind and its id, written `owner/<id>` as a memory is. */
final readonly class ItemRef
{
    public function __construct(public Mind $mind, public Id $id)
    {
    }

    public static function from(string $ref, string $field): self|InvalidValue
    {
        $ref = MemoryRef::from($ref, $field);

        return $ref instanceof MemoryRef ? new self($ref->mind, $ref->id) : $ref;
    }

    public function asString(): string
    {
        return $this->mind->value . '/' . $this->id->asString();
    }
}
