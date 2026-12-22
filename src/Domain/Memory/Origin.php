<?php

declare(strict_types=1);

namespace App\Domain\Memory;

/**
 * Where a memory came from ("experienced it", "the owner said so"), possibly a memory itself
 * (the friend, the show), and the words behind it, quoted as they were said.
 */
final readonly class Origin
{
    private function __construct(public string $text, public ?MemoryRef $memory, public ?string $evidence)
    {
    }

    public static function of(string $text, ?MemoryRef $memory = null, ?string $evidence = null): self|InvalidValue
    {
        $text = trim($text);
        if ($text === '') {
            return new InvalidValue('origin', 'is empty: say where the memory came from');
        }
        $evidence = $evidence === null || trim($evidence) === '' ? null : $evidence;

        return new self($text, $memory, $evidence);
    }

    /** The same words with this memory behind them, or none. */
    public function cameFrom(?MemoryRef $memory): self
    {
        return new self($this->text, $memory, $this->evidence);
    }
}
