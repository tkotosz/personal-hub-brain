<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\GetMemory\ReadModel\MemoryViews;
use App\Application\RemoveReference\Data\ReferenceToRemove;
use App\Application\RemoveReference\Error\LeadingReference;
use App\Application\RemoveReference\RemoveReference;
use App\Application\Shared\Data\By;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Mind;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of RemoveReference (features/remove_reference.feature). */
final class RemoveReferenceContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly Named $named,
        private readonly MemoryViews $views,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner removes the reference :address')]
    public function theOwnerRemovesTheReference(string $address): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            RemoveReference::class,
            new ReferenceToRemove(new By(Maker::Owner), $this->named->ref($address)),
        ));
    }

    #[When('the owner removes a reference that doesn\'t exist')]
    public function theOwnerRemovesNoReference(): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            RemoveReference::class,
            new ReferenceToRemove(new By(Maker::Owner), 'owner/00000000-0000-7000-8000-999999999999'),
        ));
    }

    #[Then(':title has no references')]
    public function hasNoReferences(string $title): void
    {
        Assert::same($this->views->view($this->named->memory($title), Mind::cases())->references ?? null, []);
    }

    #[Then('it is refused: the activities service finds :title by :address')]
    public function itIsRefusedAsLeading(string $title, string $address): void
    {
        Assert::eq($this->lastResult->value, new LeadingReference($address, Kind::Activity, 'activities'));
    }
}
