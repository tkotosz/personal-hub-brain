<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ChangeMemory\ChangeMemory;
use App\Application\ChangeMemory\Data\MemoryChanges;
use App\Application\CreateMemory\CreateMemory;
use App\Application\CreateMemory\Data\NewMemory;
use App\Application\EmbedMemories\Data\MemoriesEmbedded;
use App\Application\EmbedMemories\Data\MemoriesToEmbed;
use App\Application\EmbedMemories\EmbedMemories;
use App\Application\EmbedMemories\Error\EmbedderNotAnswering;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\Recorded;
use App\Domain\Meaning\Embedder;
use App\Domain\Memory\Maker;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of EmbedMemories (features/embed_memories.feature): runs of the embedding, and what they did. */
final class EmbedMemoriesContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly LastResult $lastResult,
        private readonly Named $named,
        private readonly Embedder $embedder,
    ) {
    }

    #[Given('the owner has :count notes')]
    public function theOwnerHasNotes(int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            $made = $this->pipelines->run(CreateMemory::class, new NewMemory(
                new By(Maker::Owner),
                'owner',
                'note',
                "Note {$i}",
                'the owner said so',
            ));
            Assert::isInstanceOf($made, Recorded::class, 'Setting up failed: ' . get_debug_type($made));
        }
    }

    #[Given(':title was renamed :new')]
    public function wasRenamed(string $title, string $new): void
    {
        $this->change($title, ['title' => $new]);
    }

    #[Given(':title happened on :moment')]
    public function happenedOn(string $title, string $moment): void
    {
        $this->change($title, ['happened_from' => $moment, 'happened_to' => $moment]);
    }

    #[When('the memories are embedded')]
    public function theMemoriesAreEmbedded(): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(EmbedMemories::class, new MemoriesToEmbed()));
    }

    #[Then('/^the embedding made (\d+), left (\d+) unchanged and removed (\d+)(, and more wait)?$/')]
    public function theEmbeddingMade(int $embedded, int $unchanged, int $removed, string $more = ''): void
    {
        Assert::eq(
            $this->lastResult->value,
            new MemoriesEmbedded($embedded, $unchanged, $removed, $more !== ''),
        );
    }

    #[Then('the embedding is put off: the embedder did not answer')]
    public function theEmbeddingIsPutOff(): void
    {
        Assert::eq($this->lastResult->value, new EmbedderNotAnswering('The embedder did not answer: test'));
    }

    /** Each text sent, its lines joined by " | ". */
    #[Then('/^the embedder was sent ("[^"]*"(?:, "[^"]*")*)$/')]
    public function theEmbedderWasSent(string $texts): void
    {
        Assert::same(implode(', ', array_map(
            static fn (string $text): string => '"' . str_replace("\n", ' | ', $text) . '"',
            MeaningContext::embedder($this->embedder)->passages,
        )), $texts);
    }

    /** @param array<string, mixed> $fields */
    private function change(string $title, array $fields): void
    {
        $changed = $this->pipelines->run(
            ChangeMemory::class,
            new MemoryChanges(new By(Maker::Owner), $this->named->ref($title), $fields),
        );
        Assert::isInstanceOf($changed, Recorded::class, 'Setting up failed: ' . get_debug_type($changed));
    }
}
