<?php

declare(strict_types=1);

namespace App\Application\EmbedAllAgain\Component;

use App\Application\EmbedAllAgain\Data\AllMarked;
use App\Application\EmbedAllAgain\Data\EverythingToEmbed;
use App\Domain\Meaning\MemoryVectors;
use RuntimeException;

/**
 * Every memory's vector marked stale, its text's hash forgotten, so the embedding makes each again
 * whether its text changed or not (a new model version). Until it is done, search by meaning finds
 * only the memories already made again: vectors of another version are never compared.
 */
final readonly class MarkAllStale
{
    public function __construct(private MemoryVectors $vectors)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(EverythingToEmbed $everything): AllMarked
    {
        return new AllMarked($this->vectors->markAllStale());
    }
}
