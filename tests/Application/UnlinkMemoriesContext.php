<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\Shared\Data\By;
use App\Application\UnlinkMemories\Data\LinkToRemove;
use App\Application\UnlinkMemories\UnlinkMemories;
use App\Domain\Memory\Maker;
use Behat\Behat\Context\Context;
use Behat\Step\When;
use Turnout\Pipelines;

/** The steps of UnlinkMemories (features/unlink_memories.feature). */
final class UnlinkMemoriesContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly Named $named,
    ) {
    }

    #[When('the owner removes the link :link')]
    public function theOwnerRemovesTheLinkById(string $link): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            UnlinkMemories::class,
            new LinkToRemove(new By(Maker::Owner), $link),
        ));
    }

    #[When('the owner removes the :type link from :from to :to')]
    public function theOwnerRemovesTheLink(string $type, string $from, string $to): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            UnlinkMemories::class,
            new LinkToRemove(new By(Maker::Owner), $this->named->ref("{$from} {$type} {$to}")),
        ));
    }
}
