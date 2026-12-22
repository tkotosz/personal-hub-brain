<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\EmbedMemories\Data\MemoriesEmbedded;
use App\Application\EmbedMemories\Data\MemoriesToEmbed;
use App\Application\EmbedMemories\EmbedMemories;
use App\Domain\Meaning\Embedder;
use App\Tests\Support\TestEmbedder;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/**
 * Steps the features about meaning share: what the stand-in embedder takes words to mean, whether
 * it answers, and the memories' meanings made.
 */
final class MeaningContext implements Context
{
    public function __construct(private readonly Embedder $embedder, private readonly Pipelines $pipelines)
    {
    }

    public static function embedder(Embedder $embedder): TestEmbedder
    {
        Assert::isInstanceOf($embedder, TestEmbedder::class);

        return $embedder;
    }

    #[Given('to the embedder :one means the same as :other')]
    public function toTheEmbedderTheSame(string $one, string $other): void
    {
        self::embedder($this->embedder)->same($one, $other);
    }

    #[Given('the embedder is down')]
    public function theEmbedderIsDown(): void
    {
        self::embedder($this->embedder)->down = true;
    }

    #[Given('the embedder is back')]
    public function theEmbedderIsBack(): void
    {
        self::embedder($this->embedder)->down = false;
    }

    #[Given('the memories have their meanings')]
    public function theMemoriesHaveTheirMeanings(): void
    {
        do {
            $embedded = $this->pipelines->run(EmbedMemories::class, new MemoriesToEmbed());
            Assert::isInstanceOf($embedded, MemoriesEmbedded::class, 'Setting up failed: ' . get_debug_type($embedded));
        } while ($embedded->more);
    }
}
