<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\LinkMemories\Data\LinkToMake;
use App\Application\LinkMemories\Error\AlreadyLinked;
use App\Application\LinkMemories\Error\LinkToItself;
use App\Application\LinkMemories\LinkMemories;
use App\Application\Shared\Data\By;
use App\Domain\Memory\LinkType;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryStore;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of LinkMemories (features/link_memories.feature), and what any scenario checks about links. */
final class LinkMemoriesContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly Named $named,
        private readonly MemoryStore $store,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner links :from :type to :to')]
    public function theOwnerLinks(string $from, string $type, string $to): void
    {
        $this->link(Maker::Owner, $from, $type, $to, 'confirmed');
    }

    #[When('Claude links :from :type to :to')]
    public function claudeLinks(string $from, string $type, string $to): void
    {
        $this->link(Maker::Claude, $from, $type, $to, 'confirmed');
    }

    #[When('the system proposes linking :from :type to :to')]
    public function theSystemProposes(string $from, string $type, string $to): void
    {
        $this->link(Maker::System, $from, $type, $to, 'proposed');
    }

    #[Then(':from is linked :type to :to, :status')]
    public function isLinked(string $from, string $type, string $to, string $status): void
    {
        $link = $this->store->linkBetween(
            $this->named->memory($from),
            $this->named->memory($to),
            LinkType::from($type),
        );
        Assert::notNull($link, "\"{$from}\" is not linked {$type} to \"{$to}\"");
        Assert::same($link->status->value, $status);
        Assert::same($link->mind, $this->named->memory($from)->mind);
    }

    #[Then(':from is no longer linked :type to :to')]
    public function isNoLongerLinked(string $from, string $type, string $to): void
    {
        Assert::null($this->store->linkBetween(
            $this->named->memory($from),
            $this->named->memory($to),
            LinkType::from($type),
        ));
    }

    #[Then('it is refused: :from is already linked :type to :to')]
    public function itIsRefusedAsLinked(string $from, string $type, string $to): void
    {
        $refusal = $this->lastResult->value;
        Assert::isInstanceOf($refusal, AlreadyLinked::class, 'Not refused as linked: ' . print_r($refusal, true));
        Assert::same($refusal->link->asString(), $this->named->ref("{$from} {$type} {$to}"));
    }

    #[Then('it is refused: a memory doesn\'t link to itself')]
    public function itIsRefusedAsItself(): void
    {
        Assert::isInstanceOf($this->lastResult->value, LinkToItself::class);
    }

    private function link(Maker $maker, string $from, string $type, string $to, string $status): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(LinkMemories::class, new LinkToMake(
            new By($maker),
            $this->named->ref($from),
            $this->named->ref($to),
            $type,
            $status,
        )));
    }
}
