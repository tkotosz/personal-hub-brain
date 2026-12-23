<?php

declare(strict_types=1);

namespace App\Application\ListMemories\ReadModel;

use App\Domain\Memory\Memory;

/**
 * A memory in a list: its score (0 without votes), and how many links it has, both ways, to memories
 * that are not deleted and that the reader reaches.
 */
final readonly class ListedMemory
{
    public function __construct(public Memory $memory, public float $score, public int $links)
    {
    }
}
