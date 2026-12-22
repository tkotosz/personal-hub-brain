<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ApproveGuidance\ApproveGuidance;
use App\Application\ApproveGuidance\Data\GuidanceToApprove;
use App\Application\ChangeMemory\ChangeMemory;
use App\Application\ChangeMemory\Data\MemoryChanges;
use App\Application\RemoveGuidance\Data\GuidanceRemoved;
use App\Application\RemoveGuidance\Data\GuidanceToRemove;
use App\Application\RemoveGuidance\RemoveGuidance;
use App\Application\SaveGuidance\Data\GuidanceSaved;
use App\Application\SaveGuidance\Data\GuidanceToSave;
use App\Application\SaveGuidance\SaveGuidance;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\ListedGuidance;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Error\OnlyTheOwner;
use App\Application\Shared\Error\SkillNameTaken;
use App\Application\Shared\GuidanceTexts;
use App\Domain\Guidance\Role;
use App\Domain\Memory\Maker;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use RuntimeException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** Guidance a scenario starts with, named by its title, and what any scenario checks about it. */
final class GuidanceContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Named $named,
        private readonly GuidanceTexts $texts,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('/^Claude has saved the skill "([^"]*)" for "([^"]*)" that says "([^"]*)"$/')]
    public function claudeHasSavedTheSkill(string $name, string $when, string $text): void
    {
        $this->saved(new GuidanceToSave(new By(Maker::Claude), Role::Skill, null, $name, $when, null, $text, null));
    }

    #[Given('/^the skill "([^"]*)" for "([^"]*)" that says "([^"]*)" is in force$/')]
    public function theSkillIsInForce(string $name, string $when, string $text): void
    {
        $this->claudeHasSavedTheSkill($name, $when, $text);
        $this->theOwnerHasApproved($name);
    }

    #[Given('/^the owner has saved the core memory "([^"]*)"$/')]
    public function theOwnerHasSavedTheCoreMemory(string $name): void
    {
        $this->saved(new GuidanceToSave(new By(Maker::Owner), Role::Core, null, $name, null, null, null, null));
    }

    #[Given('/^the owner has saved the core memory "([^"]*)" that says (\d+) characters$/')]
    public function theOwnerHasSavedACoreMemoryOf(string $name, int $length): void
    {
        $text = str_repeat('x', max(1, $length));
        $this->saved(new GuidanceToSave(new By(Maker::Owner), Role::Core, null, $name, null, null, $text, null));
    }

    #[Given('/^(\d+) core memories of (\d+) characters are in force$/')]
    public function coreMemoriesAreInForce(int $count, int $length): void
    {
        for ($i = 0; $i < $count; ++$i) {
            $this->theOwnerHasSavedACoreMemoryOf("{$i}", $length - 1);
            $this->theOwnerHasApproved("{$i}");
        }
    }

    #[Given('/^Claude has changed the text of the skill "([^"]*)" to "([^"]*)"$/')]
    public function claudeHasChangedTheText(string $name, string $text): void
    {
        $this->saved(new GuidanceToSave(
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

    #[Given('the owner has approved what :name says')]
    public function theOwnerHasApproved(string $name): void
    {
        $approved = $this->pipelines->run(ApproveGuidance::class, new GuidanceToApprove(
            new By(Maker::Owner),
            $this->named->ref($name),
            $this->listed($name)->current->digest(),
        ));
        Assert::isInstanceOf($approved, ListedGuidance::class, 'Setting up failed: ' . print_r($approved, true));
    }

    #[Given('the owner has removed the guidance :name')]
    public function theOwnerHasRemoved(string $name): void
    {
        $removed = $this->pipelines->run(
            RemoveGuidance::class,
            new GuidanceToRemove(new By(Maker::Owner), $this->named->ref($name)),
        );
        Assert::isInstanceOf($removed, GuidanceRemoved::class, 'Setting up failed: ' . print_r($removed, true));
    }

    #[Given('the owner has renamed :name to :title')]
    public function theOwnerHasRenamed(string $name, string $title): void
    {
        $changed = $this->pipelines->run(
            ChangeMemory::class,
            new MemoryChanges(new By(Maker::Owner), $this->named->ref($name), ['title' => $title]),
        );
        Assert::isInstanceOf($changed, Recorded::class, 'Setting up failed: ' . print_r($changed, true));
    }

    #[Then('/^the (skill|core memory) "([^"]*)" waits for (the owner|nothing), with (?:nothing|"([^"]*)") in force$/')]
    public function itWaits(string $role, string $name, string $for, string $inForce = ''): void
    {
        $listed = $this->listed($name);
        Assert::same($listed->guidance->role, $role === 'skill' ? Role::Skill : Role::Core);
        Assert::same($listed->waits(), $for === 'the owner');
        Assert::same($listed->guidance->approved->text ?? '', $inForce);
    }

    #[Then('/^the skill "([^"]*)" stays with (?:nothing|"([^"]*)") in force$/')]
    public function itStays(string $name, string $inForce = ''): void
    {
        Assert::same($this->listed($name)->guidance->approved->text ?? '', $inForce);
    }

    #[Then('it is refused: only the owner decides')]
    public function onlyTheOwnerDecides(): void
    {
        Assert::isInstanceOf($this->lastResult->value, OnlyTheOwner::class);
    }

    #[Then('it is refused: another skill is called :name')]
    public function anotherSkillIsCalled(string $name): void
    {
        $refusal = $this->lastResult->value;
        Assert::isInstanceOf($refusal, SkillNameTaken::class, print_r($refusal, true));
        Assert::same($this->named->nameOf($refusal->existing->asString()), $name);
    }

    private function saved(GuidanceToSave $save): void
    {
        $saved = $this->pipelines->run(SaveGuidance::class, $save);
        Assert::isInstanceOf($saved, GuidanceSaved::class, 'Setting up failed: ' . print_r($saved, true));
        if ($save->name !== null) {
            $this->named->name($save->name, $saved->saved->guidance->memory->asString());
        }
    }

    private function listed(string $name): ListedGuidance
    {
        if (!$this->named->has($name) && $this->lastResult->value instanceof GuidanceSaved) {
            $this->named->name($name, $this->lastResult->value->saved->guidance->memory->asString());
        }
        foreach ($this->texts->all() as $listed) {
            if ($listed->guidance->memory->asString() === $this->named->ref($name)) {
                return $listed;
            }
        }

        throw new RuntimeException("\"{$name}\" does not guide");
    }
}
