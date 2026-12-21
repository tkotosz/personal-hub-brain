<?php

declare(strict_types=1);

namespace App\Application\EmbedText\Data;

/** A text to embed, and what it is: `question` (searched with) or `passage` (a memory's text). */
final readonly class TextToEmbed
{
    public function __construct(public string $role, public string $text)
    {
    }
}
