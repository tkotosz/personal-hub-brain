<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\RemoveAlias\Data\AliasToRemove;
use App\Application\RemoveAlias\RemoveAlias;
use App\Application\Shared\Data\By;
use App\Domain\Memory\Maker;
use Behat\Behat\Context\Context;
use Behat\Step\When;
use Turnout\Pipelines;

/** The steps of RemoveAlias (features/remove_alias.feature). */
final class RemoveAliasContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly Named $named
    ) {
    }

    #[When('the owner removes the alias :alias')]
    public function theOwnerRemovesTheAlias(string $alias): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            RemoveAlias::class,
            new AliasToRemove(new By(Maker::Owner), $this->named->ref($alias)),
        ));
    }

    #[When('the owner removes an alias that doesn\'t exist')]
    public function theOwnerRemovesNoAlias(): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            RemoveAlias::class,
            new AliasToRemove(new By(Maker::Owner), 'owner/00000000-0000-7000-8000-999999999999'),
        ));
    }
}
