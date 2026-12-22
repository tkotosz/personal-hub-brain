<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\FindByAddress\Data\WhichAddress;
use App\Application\FindByAddress\FindByAddress;
use App\Application\Shared\Error\NotFound;
use App\Domain\Memory\Maker;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of FindByAddress (features/find_by_address.feature); what is read is GetMemory's. */
final class FindByAddressContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner looks for the address :address')]
    public function theOwnerLooksFor(string $address): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            FindByAddress::class,
            new WhichAddress(Maker::Owner, $address),
        ));
    }

    #[Then('it is refused: no memory has the address :address')]
    public function noMemoryHasIt(string $address): void
    {
        Assert::eq($this->lastResult->value, new NotFound('reference', $address));
    }
}
