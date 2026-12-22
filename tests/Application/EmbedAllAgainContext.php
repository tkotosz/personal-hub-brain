<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\EmbedAllAgain\Data\AllMarked;
use App\Application\EmbedAllAgain\Data\EverythingToEmbed;
use App\Application\EmbedAllAgain\EmbedAllAgain;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of EmbedAllAgain (features/embed_all_again.feature): every memory marked to embed again. */
final class EmbedAllAgainContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner has every memory embedded again')]
    public function theOwnerHasEveryMemoryEmbeddedAgain(): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(EmbedAllAgain::class, new EverythingToEmbed()));
    }

    #[Then(':count memories are marked to embed again')]
    public function memoriesAreMarked(int $count): void
    {
        Assert::eq($this->lastResult->value, new AllMarked($count));
    }
}
