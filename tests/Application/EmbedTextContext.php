<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\EmbedText\Data\TextToEmbed;
use App\Application\EmbedText\EmbedText;
use App\Domain\Meaning\Embedding;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of EmbedText (features/embed_text.feature): texts the embedder embeds, and their vectors. */
final class EmbedTextContext implements Context
{
    /** @var list<Embedding> the vectors made in the scenario, in order */
    private array $made = [];

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('/^the embedder embeds "([^"]*)" as an? (\w+)$/')]
    public function theEmbedderEmbeds(string $text, string $role): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(EmbedText::class, new TextToEmbed($role, $text)));
        if ($this->lastResult->value instanceof Embedding) {
            $this->made[] = $this->lastResult->value;
        }
    }

    #[Then('the vector is made by :model')]
    public function theVectorIsMadeBy(string $model): void
    {
        Assert::same($this->last()->model, $model);
    }

    #[Then('the vector is the same as the first')]
    public function theVectorIsTheSame(): void
    {
        Assert::true($this->last()->vector->equals($this->first()->vector));
    }

    #[Then('the vector differs from the first')]
    public function theVectorDiffers(): void
    {
        Assert::false($this->last()->vector->equals($this->first()->vector));
    }

    private function last(): Embedding
    {
        $last = $this->lastResult->value;
        Assert::isInstanceOf($last, Embedding::class, 'No vector: ' . get_debug_type($last));

        return $last;
    }

    private function first(): Embedding
    {
        Assert::notEmpty($this->made, 'No vector was made');

        return $this->made[0];
    }
}
