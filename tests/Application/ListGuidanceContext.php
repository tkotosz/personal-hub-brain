<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ListGuidance\Data\GuidanceList;
use App\Application\ListGuidance\Data\GuidanceToList;
use App\Application\ListGuidance\ListGuidance;
use App\Application\Shared\Data\ListedGuidance;
use App\Domain\Guidance\Role;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of ListGuidance (features/list_guidance.feature). */
final class ListGuidanceContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner lists the guidance')]
    public function theOwnerListsTheGuidance(): void
    {
        $this->list(new GuidanceToList(null, null));
    }

    #[When('the owner lists the core memories')]
    public function theOwnerListsTheCoreMemories(): void
    {
        $this->list(new GuidanceToList(Role::Core, null));
    }

    #[When('Claude reads the skill :name')]
    public function claudeReadsTheSkill(string $name): void
    {
        $this->list(new GuidanceToList(Role::Skill, $name));
    }

    #[Then('/^the listed guidance is: (.+)$/')]
    public function theListedGuidanceIs(string $names): void
    {
        $list = $this->lastResult->value;
        Assert::isInstanceOf($list, GuidanceList::class, print_r($list, true));
        Assert::same(implode(', ', array_map(
            static fn (ListedGuidance $listed): string => $listed->current->name,
            $list->guidance,
        )), $names);
    }

    private function list(GuidanceToList $list): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(ListGuidance::class, $list));
    }
}
