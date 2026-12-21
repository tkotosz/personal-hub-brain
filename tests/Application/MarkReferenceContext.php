<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\MarkReference\Data\ReferenceMark;
use App\Application\MarkReference\MarkReference;
use App\Application\Shared\Data\By;
use App\Domain\Memory\ItemRef;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Moment;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Safe\DateTimeImmutable;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of MarkReference (features/mark_reference.feature). */
final class MarkReferenceContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly Named $named,
        private readonly MemoryStore $store,
    ) {
    }

    #[When('the system marks the reference :address :mark since :since')]
    public function theSystemMarks(string $address, string $mark, string $since): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            MarkReference::class,
            new ReferenceMark(new By(Maker::System), $this->named->ref($address), $mark, $since),
        ));
    }

    #[Then('the reference :address is :mark since :since')]
    public function theReferenceIsMarked(string $address, string $mark, string $since): void
    {
        $ref = ItemRef::from($this->named->ref($address), 'reference');
        Assert::isInstanceOf($ref, ItemRef::class);
        $reference = $this->store->reference($ref->mind, $ref->id);
        Assert::notNull($reference);
        $marked = $mark === 'gone' ? $reference->goneAt : $reference->brokenAt;
        Assert::notNull($marked, "The reference is not marked {$mark}");
        Assert::same(Moment::write($marked), Moment::write(new DateTimeImmutable($since)));
    }
}
