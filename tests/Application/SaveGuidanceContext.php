<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\SaveGuidance\Data\GuidanceSaved;
use App\Application\SaveGuidance\Data\GuidanceToSave;
use App\Application\SaveGuidance\Error\HasAnotherRole;
use App\Application\SaveGuidance\Error\SeveralNotes;
use App\Application\SaveGuidance\SaveGuidance;
use App\Application\Shared\Data\By;
use App\Domain\Guidance\Role;
use App\Domain\Memory\Maker;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of SaveGuidance (features/save_guidance.feature). */
final class SaveGuidanceContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly Named $named,
        private readonly Kept $kept,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('/^Claude saves the skill "([^"]*)" for "([^"]*)" that says "([^"]*)"$/')]
    public function claudeSavesTheSkill(string $name, string $when, string $text): void
    {
        $this->save(new GuidanceToSave(new By(Maker::Claude), Role::Skill, null, $name, $when, null, $text, null));
    }

    #[When('/^the owner saves the core memory "([^"]*)"$/')]
    public function theOwnerSavesTheCoreMemory(string $name): void
    {
        $this->save(new GuidanceToSave(new By(Maker::Owner), Role::Core, null, $name, null, null, null, null));
    }

    #[When('/^Claude changes the text of the skill "([^"]*)" to "([^"]*)"$/')]
    public function claudeChangesTheText(string $name, string $text): void
    {
        $this->save(new GuidanceToSave(
            new By(Maker::Claude),
            Role::Skill,
            $this->named->ref($name),
            null,
            null,
            null,
            $text,
            null,
        ));
    }

    #[When('Claude saves :title as a core memory')]
    public function claudeSavesAsACoreMemory(string $title): void
    {
        $this->save(new GuidanceToSave(
            new By(Maker::Claude),
            Role::Core,
            $this->named->ref($title),
            null,
            null,
            null,
            null,
            null,
        ));
    }

    #[Then('the guidance :name says :text and applies when :when')]
    public function theGuidanceSays(string $name, string $text, string $when): void
    {
        $saved = $this->lastResult->value;
        Assert::isInstanceOf($saved, GuidanceSaved::class, print_r($saved, true));
        Assert::same($saved->saved->current->name, $name);
        Assert::same($saved->saved->current->text, $text);
        Assert::same($saved->saved->current->appliesWhen, $when);
    }

    #[Then('/^"([^"]*)" is a (\w+) in the (\w+) mind made by (\w+)$/')]
    public function itIsAMemory(string $name, string $kind, string $mind, string $maker): void
    {
        $memory = $this->kept->memory($name);
        Assert::same($memory->kind->value, $kind);
        Assert::same($memory->ref->mind->value, $mind);
        Assert::same($memory->madeBy->value, $maker);
    }

    #[Then('/^it is refused: it is (core|skill) guidance already$/')]
    public function itHasAnotherRole(string $role): void
    {
        $refusal = $this->lastResult->value;
        Assert::isInstanceOf($refusal, HasAnotherRole::class, print_r($refusal, true));
        Assert::same($refusal->guidance->role->value, $role);
    }

    #[Then('it is refused: its text is :count notes')]
    public function itHasSeveralNotes(int $count): void
    {
        $refusal = $this->lastResult->value;
        Assert::isInstanceOf($refusal, SeveralNotes::class, print_r($refusal, true));
        Assert::same($refusal->notes, $count);
    }

    private function save(GuidanceToSave $save): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(SaveGuidance::class, $save));
    }
}
