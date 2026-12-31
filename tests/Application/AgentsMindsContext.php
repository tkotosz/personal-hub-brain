<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AddAlias\AddAlias;
use App\Application\AddAlias\Data\AliasToAdd;
use App\Application\AddNote\AddNote;
use App\Application\AddNote\Data\NoteToAdd;
use App\Application\AddReference\AddReference;
use App\Application\AttachFile\AttachFile;
use App\Application\AttachFile\Data\FileToAttach;
use App\Application\ChangeMemory\ChangeMemory;
use App\Application\ChangeMemory\Data\MemoryChanges;
use App\Application\ChangeNote\ChangeNote;
use App\Application\ChangeNote\Data\NoteChange;
use App\Application\CountOpening\CountOpening;
use App\Application\CountOpening\Data\MemoryOpened;
use App\Application\CreateMemory\CreateMemory;
use App\Application\CreateMemory\Data\NewMemory;
use App\Application\DeleteMemory\Data\MemoryToDelete;
use App\Application\DeleteMemory\DeleteMemory;
use App\Application\FindByAddress\Data\WhichAddress;
use App\Application\FindByAddress\FindByAddress;
use App\Application\GetMemory\Data\WhichMemory;
use App\Application\GetMemory\GetMemory;
use App\Application\GetMemory\ReadModel\MemoryView;
use App\Application\LinkMemories\Data\LinkToMake;
use App\Application\LinkMemories\LinkMemories;
use App\Application\MarkReference\Data\ReferenceMark;
use App\Application\MarkReference\MarkReference;
use App\Application\MergeMemories\Data\MemoriesToMerge;
use App\Application\MergeMemories\MergeMemories;
use App\Application\ReadCore\Data\CoreToRead;
use App\Application\ReadCore\ReadCore;
use App\Application\RecentActions\Data\PageOfActions;
use App\Application\RecentActions\RecentActions;
use App\Application\RemoveAlias\Data\AliasToRemove;
use App\Application\RemoveAlias\RemoveAlias;
use App\Application\RemoveNote\Data\NoteToRemove;
use App\Application\RemoveNote\RemoveNote;
use App\Application\RemoveReference\Data\ReferenceToRemove;
use App\Application\RemoveReference\RemoveReference;
use App\Application\RestoreMemory\Data\MemoryToRestore;
use App\Application\RestoreMemory\RestoreMemory;
use App\Application\SaveGuidance\Data\GuidanceToSave;
use App\Application\SaveGuidance\SaveGuidance;
use App\Application\SearchMemories\Data\SearchQuery;
use App\Application\SearchMemories\SearchMemories;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\Core;
use App\Application\Shared\Data\CoreMemory;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Data\ReferenceToAdd;
use App\Application\UndoAction\Data\ActionToUndo;
use App\Application\UndoAction\Error\UndoBlocked;
use App\Application\UndoAction\UndoAction;
use App\Application\UnlinkMemories\Data\LinkToRemove;
use App\Application\UnlinkMemories\UnlinkMemories;
use App\Application\UnmergeMemories\Data\MergeToTakeBack;
use App\Application\UnmergeMemories\UnmergeMemories;
use App\Domain\Guidance\Role;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Mind;
use App\Domain\Voting\VoteBook;
use App\Infrastructure\Memory\InMemoryMemoryStore;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Safe\DateTimeImmutable;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of features/agents_minds.feature: what one agent does, and what it sees of another's mind. */
final class AgentsMindsContext implements Context
{
    private const string WHO = '(Claude|ChatGPT|Gemini|Muse)';

    /** @var array<string, string> the action that made a memory, by its title */
    private array $made = [];

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly Named $named,
        private readonly Kept $kept,
        private readonly LastResult $lastResult,
        private readonly InMemoryMemoryStore $store,
        private readonly VoteBook $votes,
    ) {
    }

    #[Given('/^(ChatGPT|Gemini) has a (\w+) called "([^"]+)"$/')]
    public function anAgentHas(string $agent, string $kind, string $title): void
    {
        $this->made($title, $this->pipelines->run(CreateMemory::class, new NewMemory(
            self::by($agent),
            strtolower($agent),
            $kind,
            $title,
            "{$agent} learned it",
        )));
    }

    #[Given('/^ChatGPT keeps a note called "([^"]+)" that happened in "([^"]+)"$/')]
    public function anAgentKeepsOfAPlace(string $title, string $place): void
    {
        $this->made($title, $this->pipelines->run(CreateMemory::class, new NewMemory(
            new By(Maker::ChatGpt),
            'chatgpt',
            'note',
            $title,
            'ChatGPT learned it',
            happenedIn: $this->named->ref($place),
        )));
    }

    #[Given('/^Claude makes a topic called "([^"]+)" for the owner$/')]
    public function claudeMakesForTheOwner(string $title): void
    {
        $this->made($title, $this->pipelines->run(
            CreateMemory::class,
            new NewMemory(new By(Maker::Claude), 'owner', 'topic', $title, 'the owner said so'),
        ));
    }

    #[Given('/^ChatGPT renames "([^"]+)" to "([^"]+)"$/')]
    public function chatGptRenames(string $title, string $new): void
    {
        self::recorded($this->pipelines->run(
            ChangeMemory::class,
            new MemoryChanges(new By(Maker::ChatGpt), $this->named->ref($title), ['title' => $new]),
        ));
    }

    #[Given('/^ChatGPT links "([^"]+)" to "([^"]+)"$/')]
    public function chatGptLinks(string $from, string $to): void
    {
        self::recorded($this->pipelines->run(
            LinkMemories::class,
            new LinkToMake(new By(Maker::ChatGpt), $this->named->ref($from), $this->named->ref($to), 'about'),
        ));
    }

    #[When('/^' . self::WHO . ' makes a note called "([^"]+)" in (\w+\'s|the owner\'s) mind$/')]
    public function anAgentMakesANote(string $agent, string $title, string $mind): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(CreateMemory::class, new NewMemory(
            self::by($agent),
            self::mind($mind),
            'note',
            $title,
            'learned today',
        )));
    }

    #[Then('/^there is a note called "([^"]+)" in (\w+\'s|the owner\'s) mind, made by (ChatGPT|Gemini|Muse)$/')]
    public function thereIsANote(string $title, string $mind, string $agent): void
    {
        $memory = $this->kept->memory($title);
        Assert::same($memory->ref->mind->value, self::mind($mind));
        Assert::same($memory->madeBy, self::by($agent)->maker);
    }

    #[When('/^Claude tries to (.+) "([^"]+)"$/')]
    public function claudeTriesTo(string $what, string $name): void
    {
        $by = new By(Maker::Claude);
        $ref = $this->named->ref($name);
        $own = $this->named->ref('Tea is at four');
        $file = '00000000-0000-7000-8000-000000000777';
        $try = match ($what) {
            'read' => fn (): mixed => $this->pipelines->run(GetMemory::class, new WhichMemory(Maker::Claude, $ref)),
            'rename' => fn (): mixed => $this->pipelines->run(
                ChangeMemory::class,
                new MemoryChanges($by, $ref, ['title' => 'Mine']),
            ),
            'delete' => fn (): mixed => $this->pipelines->run(DeleteMemory::class, new MemoryToDelete($by, $ref)),
            'restore' => fn (): mixed => $this->pipelines->run(RestoreMemory::class, new MemoryToRestore($by, $ref)),
            'add a note to' => fn (): mixed => $this->pipelines->run(
                AddNote::class,
                new NoteToAdd($by, $ref, 'No milk.'),
            ),
            'add an alias to' => fn (): mixed => $this->pipelines->run(
                AddAlias::class,
                new AliasToAdd($by, $ref, 'the pause'),
            ),
            'add a reference to' => fn (): mixed => $this->pipelines->run(
                AddReference::class,
                new ReferenceToAdd($by, $ref, 'https://example.com/tea'),
            ),
            'attach a file to' => fn (): mixed => $this->pipelines->run(
                AttachFile::class,
                new FileToAttach($by, $ref, $file, 'brain/tea.txt', 'tea.txt'),
            ),
            'make a rule of' => fn (): mixed => $this->pipelines->run(
                SaveGuidance::class,
                new GuidanceToSave($by, Role::Rule, $ref, null, null, null, null, null),
            ),
            'say it opened' => fn (): mixed => $this->pipelines->run(CountOpening::class, new MemoryOpened($by, $ref)),
            'link from' => fn (): mixed => $this->pipelines->run(
                LinkMemories::class,
                new LinkToMake($by, $ref, $own, 'related'),
            ),
            'link to' => fn (): mixed => $this->pipelines->run(
                LinkMemories::class,
                new LinkToMake($by, $own, $ref, 'related'),
            ),
            'merge' => fn (): mixed => $this->pipelines->run(
                MergeMemories::class,
                new MemoriesToMerge($by, $own, $ref, false),
            ),
            'merge into' => fn (): mixed => $this->pipelines->run(
                MergeMemories::class,
                new MemoriesToMerge($by, $ref, $own, false),
            ),
            'make a memory that happened in' => fn (): mixed => $this->pipelines->run(
                CreateMemory::class,
                new NewMemory($by, 'owner', 'note', 'A visit', 'the owner said so', happenedIn: $ref),
            ),
            'change the note' => fn (): mixed => $this->pipelines->run(
                ChangeNote::class,
                new NoteChange($by, $ref, 'No milk.'),
            ),
            'remove the note' => fn (): mixed => $this->pipelines->run(RemoveNote::class, new NoteToRemove($by, $ref)),
            'remove the alias' => fn (): mixed => $this->pipelines->run(
                RemoveAlias::class,
                new AliasToRemove($by, $ref),
            ),
            'remove the reference' => fn (): mixed => $this->pipelines->run(
                RemoveReference::class,
                new ReferenceToRemove($by, $ref),
            ),
            'mark the reference' => fn (): mixed => $this->pipelines->run(
                MarkReference::class,
                new ReferenceMark($by, $ref, 'gone'),
            ),
            'find the address' => fn (): mixed => $this->pipelines->run(
                FindByAddress::class,
                new WhichAddress(Maker::Claude, $name),
            ),
            'unlink' => fn (): mixed => $this->pipelines->run(UnlinkMemories::class, new LinkToRemove($by, $ref)),
            default => throw new LogicException("Not something Claude tries: {$what}"),
        };
        ($this->run)($try);
    }

    #[When('/^(Claude|ChatGPT|Gemini|the owner) searches (everything|\w+\'s mind) for "([^"]+)"$/')]
    public function searches(string $who, string $where, string $words): void
    {
        $mind = $where === 'everything' ? 'all' : self::mind(str_replace(' mind', '', $where));
        ($this->run)(fn (): mixed => $this->pipelines->run(
            SearchMemories::class,
            new SearchQuery(self::by($who)->maker, $words, null, $mind, null, null, false, null),
        ));
    }

    #[When('/^' . self::WHO . ' reads the memory "([^"]+)"$/')]
    public function anAgentReads(string $agent, string $title): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            GetMemory::class,
            new WhichMemory(self::by($agent)->maker, $this->named->ref($title)),
        ));
    }

    #[Then('they read that it happened nowhere')]
    public function itHappenedNowhere(): void
    {
        Assert::null($this->view()->happenedIn);
        Assert::null($this->view()->memory->happenedIn);
    }

    #[Then('they read that it happened in :place')]
    public function itHappenedIn(string $place): void
    {
        Assert::same($this->view()->happenedIn?->title, $place);
    }

    #[Then('they read that nothing happened there')]
    public function nothingHappenedThere(): void
    {
        Assert::same($this->view()->happenedHere, []);
        Assert::same($this->view()->happenedHereCount, 0);
    }

    #[When('/^Claude adds the address "([^"]+)" to "([^"]+)"$/')]
    public function claudeAddsTheAddress(string $address, string $title): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            AddReference::class,
            new ReferenceToAdd(new By(Maker::Claude), $this->named->ref($title), $address),
        ));
    }

    #[Then('/^' . self::WHO . ' finds "([^"]+)" at the address "([^"]+)"$/')]
    public function anAgentFinds(string $agent, string $title, string $address): void
    {
        $view = $this->pipelines->run(FindByAddress::class, new WhichAddress(self::by($agent)->maker, $address));
        Assert::isInstanceOf($view, MemoryView::class, 'Nothing found: ' . print_r($view, true));
        Assert::same($view->memory->title, $title);
    }

    #[Then('/^the core of (Claude|ChatGPT|Gemini|Muse|the owner) is: (.+)$/')]
    public function theCoreOf(string $who, string $titles): void
    {
        $core = $this->pipelines->run(ReadCore::class, new CoreToRead(self::by($who)->maker));
        Assert::isInstanceOf($core, Core::class);
        Assert::same(
            implode(', ', array_map(static fn (CoreMemory $memory): string => $memory->text->title, $core->memories)),
            $titles,
        );
    }

    #[Then('the owner can ask for the core of ChatGPT')]
    public function theOwnerCanAskForACore(): void
    {
        Assert::eq(
            $this->pipelines->run(ReadCore::class, new CoreToRead(Maker::Owner, Mind::ChatGpt)),
            $this->pipelines->run(ReadCore::class, new CoreToRead(Maker::ChatGpt)),
        );
    }

    #[Then('Claude can\'t ask for the core of ChatGPT')]
    public function claudeCantAskForAnotherCore(): void
    {
        Assert::isInstanceOf(
            $this->pipelines->run(ReadCore::class, new CoreToRead(Maker::Claude, Mind::ChatGpt)),
            InvalidValue::class,
        );
    }

    #[When('/^Gemini opens "([^"]+)"$/')]
    public function geminiOpens(string $title): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            CountOpening::class,
            new MemoryOpened(new By(Maker::Gemini), $this->named->ref($title)),
        ));
    }

    #[Then('/^"([^"]+)" has (\d+\.\d+) points$/')]
    public function hasPoints(string $title, string $points): void
    {
        $sum = 0.0;
        foreach ($this->votes->since(new DateTimeImmutable('2026-12-01')) as $vote) {
            $sum += $vote->memory->asString() === $this->named->ref($title) ? $vote->points : 0.0;
        }
        Assert::same(sprintf('%.2f', $sum), $points);
    }

    #[When('Claude lists the actions')]
    public function claudeListsTheActions(): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            RecentActions::class,
            new PageOfActions(Maker::Claude, null, null),
        ));
    }

    #[When('Claude takes back the last action')]
    public function claudeTakesBackTheLast(): void
    {
        $this->takeBack($this->lastAction());
    }

    #[When('Claude takes back the making of :title')]
    public function claudeTakesBackTheMakingOf(string $title): void
    {
        $this->takeBack($this->made[$title]);
    }

    #[When('Claude unmerges what it merged')]
    public function claudeUnmerges(): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            UnmergeMemories::class,
            new MergeToTakeBack(new By(Maker::Claude), $this->lastAction()),
        ));
    }

    #[Then('it is refused, blocked by what it can\'t see')]
    public function itIsBlockedByTheUnseen(): void
    {
        Assert::eq($this->lastResult->value, new UndoBlocked([]));
    }

    private function takeBack(string $action): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            UndoAction::class,
            new ActionToUndo(new By(Maker::Claude), $action),
        ));
    }

    private function lastAction(): string
    {
        $log = $this->store->log();
        Assert::notEmpty($log);

        return $log[array_key_last($log)]->action->id->asString();
    }

    private function made(string $title, mixed $made): void
    {
        $recorded = self::recorded($made);
        $this->named->name($title, $recorded->ref);
        $this->made[$title] = $recorded->action?->asString() ?? '';
    }

    private static function recorded(mixed $made): Recorded
    {
        Assert::isInstanceOf($made, Recorded::class, 'Setting up failed: ' . print_r($made, true));

        return $made;
    }

    private function view(): MemoryView
    {
        Assert::isInstanceOf(
            $this->lastResult->value,
            MemoryView::class,
            'Nothing read: ' . print_r($this->lastResult->value, true),
        );

        return $this->lastResult->value;
    }

    private static function by(string $who): By
    {
        return new By(Maker::from(str_replace('the ', '', strtolower($who))));
    }

    /** "Claude's", "the owner's": the mind's own name. */
    private static function mind(string $whose): string
    {
        return str_replace(['the ', '\'s'], '', strtolower($whose));
    }
}
