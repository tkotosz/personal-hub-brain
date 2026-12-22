<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CountOpening\CountOpening;
use App\Application\CountOpening\Data\MemoryOpened;
use App\Application\CountOpening\Data\OpeningSeen;
use App\Application\Shared\Data\By;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of CountOpening (features/count_opening.feature). */
final class CountOpeningContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly Named $named,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('/^(the owner|Claude|an automation|the brain) opens "([^"]*)"$/')]
    public function opens(string $who, string $name): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            CountOpening::class,
            new MemoryOpened(new By(VotesContext::maker($who)), $this->named->ref($name)),
        ));
    }

    #[Then('/^the opening (counts|does not count)$/')]
    public function theOpeningCounts(string $counts): void
    {
        $seen = $this->lastResult->value;
        Assert::isInstanceOf($seen, OpeningSeen::class, print_r($seen, true));
        Assert::same($seen->counted, $counts === 'counts');
    }
}
