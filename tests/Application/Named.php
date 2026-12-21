<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Domain\Memory\MemoryRef;
use RuntimeException;

/**
 * The memories a scenario made, by their titles, and other things it named (a note's text, an
 * alias), by what the scenario calls them: `owner/<id>`. Fresh for each scenario.
 */
final class Named
{
    /** @var array<string, string> */
    private array $refs = [];

    public function name(string $name, string $ref): void
    {
        $this->refs[$name] = $ref;
    }

    public function has(string $name): bool
    {
        return isset($this->refs[$name]);
    }

    public function ref(string $name): string
    {
        return $this->refs[$name] ?? throw new RuntimeException("Nothing called \"{$name}\" in this scenario");
    }

    public function memory(string $title): MemoryRef
    {
        $ref = MemoryRef::from($this->ref($title));

        return $ref instanceof MemoryRef ? $ref : throw new RuntimeException("\"{$title}\" is not a memory");
    }

    /** What the scenario calls this ref; the ref itself when it has no name. */
    public function nameOf(string $ref): string
    {
        $name = array_search($ref, $this->refs, true);

        return is_string($name) ? $name : $ref;
    }
}
