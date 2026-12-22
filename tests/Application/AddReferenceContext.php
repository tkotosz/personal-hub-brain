<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AddReference\AddReference;
use App\Application\GetMemory\ReadModel\MemoryViews;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Data\ReferenceToAdd;
use App\Application\Shared\Error\ReferenceTaken;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Mind;
use App\Domain\Memory\Reference;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of AddReference (features/add_reference.feature), and what any scenario checks about references. */
final class AddReferenceContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly Named $named,
        private readonly MemoryViews $views,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the system adds the reference :address to :title')]
    public function theSystemAddsTheReference(string $address, string $title): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(AddReference::class, new ReferenceToAdd(
            new By(Maker::System),
            $this->named->ref($title),
            $address,
            ['title' => $title],
        )));
        if ($this->lastResult->value instanceof Recorded) {
            $this->named->name($address, $this->lastResult->value->ref);
        }
    }

    #[Then('the references of :title are :address')]
    public function hasTheReference(string $title, string $address): void
    {
        $references = $this->views->view($this->named->memory($title), Mind::cases())->references ?? [];
        Assert::same(array_map(static fn (Reference $r): string => $r->address, $references), [$address]);
    }

    #[Then('it is refused: :address is already a reference of :title')]
    public function itIsRefusedAsTaken(string $address, string $title): void
    {
        Assert::eq($this->lastResult->value, new ReferenceTaken($address, $this->named->memory($title)));
    }
}
