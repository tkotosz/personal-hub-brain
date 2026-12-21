<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ImportMemories\Data\Imported;
use App\Application\ImportMemories\Data\RowsToImport;
use App\Application\ImportMemories\Error\AlreadyTaken;
use App\Application\ImportMemories\ImportMemories;
use App\Application\Shared\Data\By;
use App\Domain\Memory\Alias;
use App\Domain\Memory\LinkType;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Mind;
use App\Domain\Memory\Note;
use App\Domain\Memory\Reference;
use App\Tests\Support\TestRows;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of ImportMemories (features/import_memories.feature): the import's rows made up step by step. */
final class ImportMemoriesContext implements Context
{
    /** @var list<array<string, mixed>> */
    private array $memories = [];
    /** @var list<array<string, mixed>> */
    private array $notes = [];
    /** @var list<array<string, mixed>> */
    private array $aliases = [];
    /** @var list<array<string, mixed>> */
    private array $references = [];
    /** @var list<array<string, mixed>> */
    private array $links = [];

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly Named $named,
        private readonly Kept $kept,
        private readonly MemoryStore $store,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('/^the import holds an? (\w+) called "([^"]+)", made by Claude$/')]
    public function theImportHolds(string $kind, string $title): void
    {
        $this->memories[] = $this->memoryRow($kind, $title, []);
    }

    #[Given('/^the import holds an? (\w+) called "([^"]+)" that happened in "([^"]+)", made by Claude$/')]
    public function theImportHoldsIn(string $kind, string $title, string $place): void
    {
        $in = $this->refOf($place);
        $this->memories[] = $this->memoryRow($kind, $title, [
            'happened_in_mind' => $in->mind->value,
            'happened_in_id' => $in->id->asString(),
        ]);
    }

    #[Given('the import holds :title again')]
    public function theImportHoldsAgain(string $title): void
    {
        $this->memories[] = $this->memoryRow('person', $title, []);
    }

    #[Given('the import holds the note :text on :title')]
    public function theImportHoldsTheNote(string $text, string $title): void
    {
        $this->notes[] = TestRows::note($this->store->nextId(), $this->refOf($title), ['text' => $text]);
    }

    #[Given('the import holds a note on :title without its text')]
    public function theImportHoldsANoteWithoutText(string $title): void
    {
        $note = TestRows::note($this->store->nextId(), $this->refOf($title));
        unset($note['text']);
        $this->notes[] = $note;
    }

    #[Given('the import holds the alias :alias on :title')]
    public function theImportHoldsTheAlias(string $alias, string $title): void
    {
        $this->aliases[] = TestRows::alias($this->store->nextId(), $this->refOf($title), [
            'alias' => $alias,
            'made_by' => 'claude',
        ]);
    }

    #[Given('the import holds the reference :address on :title')]
    public function theImportHoldsTheReference(string $address, string $title): void
    {
        $this->references[] = TestRows::reference($this->store->nextId(), $this->refOf($title), [
            'address' => $address,
            'small_copy' => [],
            'made_by' => 'claude',
        ]);
    }

    #[Given('the import holds a :type link from :from to :to')]
    public function theImportHoldsALink(string $type, string $from, string $to): void
    {
        $this->links[] = TestRows::link($this->store->nextId(), $this->refOf($from), $this->refOf($to), [
            'type' => $type,
        ]);
    }

    #[Given('the import holds a :type link from :from to a memory that is nowhere')]
    public function theImportHoldsALinkToNowhere(string $type, string $from): void
    {
        $nowhere = new MemoryRef(Mind::Owner, $this->store->nextId());
        $this->links[] = TestRows::link($this->store->nextId(), $this->refOf($from), $nowhere, ['type' => $type]);
    }

    #[When('the system imports it')]
    public function theSystemImportsIt(): void
    {
        $this->import(dryRun: false);
    }

    #[When('the system checks the import without recording it')]
    public function theSystemChecksIt(): void
    {
        $this->import(dryRun: true);
    }

    #[Then(':title is in the brain with the id it had, made by Claude')]
    public function isInTheBrain(string $title): void
    {
        $memory = $this->kept->memory($title);
        Assert::same($memory->ref->asString(), $this->named->ref($title));
        Assert::same($memory->madeBy, Maker::Claude);
    }

    #[Then(':title has the note :text, written by Claude')]
    public function hasTheNote(string $title, string $text): void
    {
        $notes = array_map(
            static fn (Note $note): string => "{$note->text} ({$note->madeBy->value})",
            $this->store->notesOf($this->named->memory($title)),
        );
        Assert::same($notes, ["{$text} (claude)"]);
    }

    #[Then(':title is found by the alias :alias')]
    public function isAlsoKnownAs(string $title, string $alias): void
    {
        Assert::same(
            array_map(
                static fn (Alias $kept): string => $kept->name,
                $this->store->aliasesOf($this->named->memory($title)),
            ),
            [$alias],
        );
    }

    #[Then(':title refers to :address')]
    public function refersTo(string $title, string $address): void
    {
        Assert::same(
            array_map(
                static fn (Reference $kept): string => $kept->address,
                $this->store->referencesOf($this->named->memory($title)),
            ),
            [$address],
        );
    }

    #[Then(':from is linked :type to :to')]
    public function isLinked(string $from, string $type, string $to): void
    {
        $linkType = LinkType::from($type);
        Assert::notNull($this->store->linkBetween($this->named->memory($from), $this->named->memory($to), $linkType));
    }

    #[Then('it would import :memories memory and :notes note')]
    public function itWouldImport(int $memories, int $notes): void
    {
        $imported = $this->lastResult->value;
        Assert::isInstanceOf($imported, Imported::class, 'Not imported: ' . print_r($imported, true));
        Assert::same([$imported->memories, $imported->notes, $imported->action], [$memories, $notes, null]);
    }

    #[Then('/^it is refused: the (.+?) "([^"]+)" is already there$/')]
    public function itIsRefusedAsTaken(string $what, string $ref): void
    {
        $refusal = $this->lastResult->value;
        Assert::isInstanceOf($refusal, AlreadyTaken::class, 'Not refused as taken: ' . print_r($refusal, true));
        Assert::same($refusal->what, $what);
        $parts = explode(' ', $refusal->ref, 2);
        Assert::same($this->named->nameOf($parts[0]) . (isset($parts[1]) ? " {$parts[1]}" : ''), $ref);
    }

    private function import(bool $dryRun): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(ImportMemories::class, new RowsToImport(
            new By(Maker::System),
            $this->memories,
            $this->notes,
            $this->aliases,
            $this->references,
            $this->links,
            $dryRun,
        )));
    }

    /** The memory a scenario calls this, given a new id when the import first mentions it. */
    private function refOf(string $title): MemoryRef
    {
        if (!$this->named->has($title)) {
            $this->named->name($title, new MemoryRef(Mind::Owner, $this->store->nextId())->asString());
        }

        return $this->named->memory($title);
    }

    /**
     * @param array<string, mixed> $with
     * @return array<string, mixed>
     */
    private function memoryRow(string $kind, string $title, array $with): array
    {
        $ref = $this->refOf($title);

        return TestRows::memory($ref->id, $ref->mind, [
            'kind' => $kind,
            'title' => $title,
            'evidence' => null,
            'happened_from' => null,
            'happened_to' => null,
            'happened_shape' => null,
            'recorded_shape' => null,
            'properties' => [],
            'made_by' => 'claude',
            ...$with,
        ]);
    }
}
