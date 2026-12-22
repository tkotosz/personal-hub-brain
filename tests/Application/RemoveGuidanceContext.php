<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\RemoveGuidance\Data\GuidanceToRemove;
use App\Application\RemoveGuidance\RemoveGuidance;
use App\Application\Shared\Data\By;
use App\Domain\Guidance\GuidanceBook;
use App\Domain\Memory\Maker;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of RemoveGuidance (features/remove_guidance.feature). */
final class RemoveGuidanceContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly Named $named,
        private readonly GuidanceBook $book,
    ) {
    }

    #[When('/^(the owner|Claude) removes the guidance "([^"]*)"$/')]
    public function removes(string $who, string $name): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(RemoveGuidance::class, new GuidanceToRemove(
            new By($who === 'Claude' ? Maker::Claude : Maker::Owner),
            $this->named->ref($name),
        )));
    }

    #[Then('nothing guides Claude')]
    public function nothingGuides(): void
    {
        Assert::same($this->book->all(), []);
    }
}
