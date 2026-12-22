<?php

declare(strict_types=1);

namespace App\Application\EmbedMemories\Component;

use App\Application\EmbedMemories\Data\MemoriesEmbedded;
use App\Application\EmbedMemories\Data\MemoriesToEmbed;
use App\Application\EmbedMemories\Error\EmbedderNotAnswering;
use App\Domain\Meaning\Embedder;
use App\Domain\Meaning\EmbedderDown;
use App\Domain\Meaning\MeaningText;
use App\Domain\Meaning\MemoryVectors;
use App\Domain\Meaning\TextRole;
use RuntimeException;

/**
 * A batch of the stale memories (at most 20, the latest changed first): a gone or deleted one
 * loses its vector; one whose text has the hash of the text its vector was made from keeps it (a
 * change of its properties only, from its service); the others are sent to the embedder together
 * and keep the vectors it gives. A memory changed again meanwhile stays stale, for the next batch.
 * When the embedder does not answer, nothing is kept for the memories waiting for it: they stay
 * stale for the next try.
 */
final readonly class EmbedStale
{
    /** Small, so the worker's events and a stop never wait long for a batch of passages. */
    public const int BATCH = 20;

    public function __construct(private MemoryVectors $vectors, private Embedder $embedder)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(MemoriesToEmbed $batch): MemoriesEmbedded|EmbedderNotAnswering
    {
        $stale = $this->vectors->stale(self::BATCH);
        $toEmbed = [];
        $unchanged = 0;
        $removed = 0;
        foreach ($stale as $memory) {
            if ($memory->kind === null) {
                $this->vectors->remove($memory);
                $removed++;
                continue;
            }
            $text = MeaningText::of(
                $memory->kind,
                $memory->title,
                $memory->aliases,
                $memory->notes,
                $memory->properties,
                $memory->evidence,
            );
            $hash = MeaningText::hash($text);
            if ($memory->keptHash === $hash) {
                $this->vectors->unchanged($memory);
                $unchanged++;
                continue;
            }
            $toEmbed[] = [$memory, $text, $hash];
        }
        $embedded = [];
        if ($toEmbed !== []) {
            try {
                $embedded = $this->embedder->embed(TextRole::Passage, array_column($toEmbed, 1));
            } catch (EmbedderDown $down) {
                return new EmbedderNotAnswering($down->getMessage());
            }
            if (count($embedded) !== count($toEmbed)) {
                return new EmbedderNotAnswering(
                    'The embedder gave ' . count($embedded) . ' vectors for ' . count($toEmbed) . ' texts',
                );
            }
            foreach ($toEmbed as $i => [$memory, , $hash]) {
                $this->vectors->keep($memory, $hash, $embedded[$i]);
            }
        }

        return new MemoriesEmbedded(count($toEmbed), $unchanged, $removed, count($stale) === self::BATCH);
    }
}
