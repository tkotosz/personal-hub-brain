<?php

declare(strict_types=1);

namespace App\Presentation\Embedder;

use LogicException;

/** A request to embed, as it waits: its texts, and the vectors made for them so far. */
final class Pending
{
    /** @var list<list<float>> the vectors made so far, in the texts' order */
    public array $vectors = [];

    public ?string $model = null;

    /** @param non-empty-list<string> $texts */
    public function __construct(
        public readonly int $connection,
        public readonly string $role,
        public readonly array $texts,
    ) {
    }

    /** The text to embed next: a request whose texts all have their vectors is answered, and leaves the queue. */
    public function nextText(): string
    {
        return $this->texts[count($this->vectors)] ?? throw new LogicException('Every text has its vector');
    }

    public function isDone(): bool
    {
        return count($this->vectors) === count($this->texts);
    }
}
