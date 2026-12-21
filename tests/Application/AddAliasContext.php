<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AddAlias\AddAlias;
use App\Application\AddAlias\Data\AliasToAdd;
use App\Application\AddAlias\Error\AliasTaken;
use App\Application\Shared\Data\By;
use App\Domain\Memory\Alias;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryStore;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of AddAlias (features/add_alias.feature), and what any scenario checks about aliases. */
final class AddAliasContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly Named $named,
        private readonly MemoryStore $store,
        private readonly LastResult $lastResult,
        private readonly Kept $kept,
    ) {
    }

    #[When('the owner also calls :title :alias')]
    public function theOwnerAlsoCalls(string $title, string $alias): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            AddAlias::class,
            new AliasToAdd(new By(Maker::Owner), $this->named->ref($title), $alias),
        ));
    }

    #[Then(':title is also called :alias')]
    public function isAlsoCalled(string $title, string $alias): void
    {
        Assert::inArray($alias, $this->aliases($title));
    }

    #[Then(':title is called :name')]
    public function isCalled(string $title, string $name): void
    {
        Assert::same($this->kept->memory($title)->title, $name);
    }

    #[Then(':title is no longer called :alias')]
    public function isNoLongerCalled(string $title, string $alias): void
    {
        Assert::notInArray($alias, $this->aliases($title));
    }

    #[Then('it is refused: :title is already called :alias')]
    public function itIsRefusedAsTaken(string $title, string $alias): void
    {
        Assert::isInstanceOf($this->lastResult->value, AliasTaken::class);
        Assert::same($this->lastResult->value->alias, $alias);
    }

    /** @return list<string> */
    private function aliases(string $title): array
    {
        return array_map(
            static fn (Alias $alias): string => $alias->name,
            $this->store->aliasesOf($this->named->memory($title)),
        );
    }
}
