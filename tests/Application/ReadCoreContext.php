<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ReadCore\Data\CoreToRead;
use App\Application\ReadCore\ReadCore;
use App\Application\SaveGuidance\Data\GuidanceSaved;
use App\Application\SaveGuidance\Data\GuidanceToSave;
use App\Application\SaveGuidance\SaveGuidance;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\Core;
use App\Application\Shared\Data\CoreMemory;
use App\Domain\Guidance\Role;
use App\Domain\Memory\Maker;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use RuntimeException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of ReadCore (features/read_core.feature). */
final class ReadCoreContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly Named $named,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('Claude has asked for :name to be a rule')]
    public function claudeHasAskedForARule(string $name): void
    {
        $saved = $this->pipelines->run(SaveGuidance::class, new GuidanceToSave(
            new By(Maker::Claude),
            Role::Rule,
            $this->named->ref($name),
            null,
            null,
            null,
            null,
            null,
        ));
        Assert::isInstanceOf($saved, GuidanceSaved::class, 'Setting up failed: ' . print_r($saved, true));
    }

    #[When('Claude reads the core')]
    public function claudeReadsTheCore(): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(ReadCore::class, new CoreToRead(Maker::Claude)));
    }

    #[Then('the core is empty')]
    public function theCoreIsEmpty(): void
    {
        Assert::same(self::titles($this->core()->memories), []);
        Assert::same($this->core()->length, 0);
    }

    #[Then('/^the core is: (.+)$/')]
    public function theCoreIs(string $titles): void
    {
        Assert::same(implode(', ', self::titles($this->core()->memories)), $titles);
    }

    #[Then('/^the core has (\d+) memories$/')]
    public function theCoreHas(int $count): void
    {
        Assert::count($this->core()->memories, $count);
    }

    #[Then('/^it takes (\d+) characters$/')]
    public function itTakes(int $length): void
    {
        Assert::same($this->core()->length, $length);
    }

    #[Then('no memory is next')]
    public function noMemoryIsNext(): void
    {
        Assert::same(self::titles($this->core()->next), []);
    }

    #[Then('/^next is: (.+)$/')]
    public function nextIs(string $titles): void
    {
        Assert::same(implode(', ', self::titles($this->core()->next)), $titles);
    }

    #[Then('/^(\d+) memories are next$/')]
    public function memoriesAreNext(int $count): void
    {
        Assert::count($this->core()->next, $count);
    }

    #[Then('the core says of :name: :text')]
    public function theCoreSays(string $name, string $text): void
    {
        $memory = $this->inCore($name);
        Assert::same(str_replace("\n\n", ' / ', $memory->text->text ?? ''), $text);
        Assert::false($memory->text->isCut);
    }

    #[Then(':name has :score of a vote left')]
    public function hasLeft(string $name, string $score): void
    {
        Assert::same(number_format($this->inCore($name)->voted->score, 2), $score);
    }

    private function core(): Core
    {
        $core = $this->lastResult->value;
        Assert::isInstanceOf($core, Core::class, print_r($core, true));

        return $core;
    }

    private function inCore(string $name): CoreMemory
    {
        foreach ($this->core()->memories as $memory) {
            if ($memory->voted->memory->asString() === $this->named->ref($name)) {
                return $memory;
            }
        }

        throw new RuntimeException("\"{$name}\" is not in the core");
    }

    /**
     * @param list<CoreMemory> $memories
     * @return list<string>
     */
    private static function titles(array $memories): array
    {
        return array_map(static fn (CoreMemory $memory): string => $memory->text->title, $memories);
    }
}
