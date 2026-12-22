<?php

declare(strict_types=1);

namespace App\Application\SaveGuidance\Component;

use App\Application\SaveGuidance\Data\GuidanceToRecord;
use App\Application\SaveGuidance\Data\GuidanceToSave;
use App\Application\SaveGuidance\Error\HasAnotherRole;
use App\Application\SaveGuidance\Error\SeveralNotes;
use App\Application\Shared\Data\ListedGuidance;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Error\SkillNameTaken;
use App\Application\Shared\GuidanceTexts;
use App\Application\Shared\Memories;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\Table;
use App\Domain\Guidance\Guidance;
use App\Domain\Guidance\GuidanceBook;
use App\Domain\Guidance\GuidanceText;
use App\Domain\Guidance\Role;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Mind;
use App\Domain\Memory\Moment;
use App\Domain\Memory\Note;
use Psr\Clock\ClockInterface;
use RuntimeException;

/**
 * The memory and its note as they will be, checked as what they are to be: a rule or a skill. A
 * new one is a note in the owner's mind, where every agent reads it. What is in force already
 * stays in force until the owner approves.
 */
final readonly class MakeGuidance
{
    public function __construct(
        private Memories $memories,
        private MemoryStore $store,
        private GuidanceBook $book,
        private GuidanceTexts $texts,
        private ClockInterface $clock,
    ) {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(
        GuidanceToSave $save,
    ): GuidanceToRecord|InvalidValue|NotFound|MemoryIsDeleted|HasAnotherRole|SeveralNotes|SkillNameTaken {
        $before = $save->memory === null ? null : $this->memories->live($save->by, $save->memory);
        if ($before !== null && !$before instanceof Memory) {
            return $before;
        }
        if ($before?->kind->leadingService() !== null) {
            return new InvalidValue('memory', "is an {$before->kind->value} record: it can't guide an agent");
        }
        if ($before !== null && $before->ref->mind !== Mind::Owner) {
            return new InvalidValue('memory', "is in an agent's own mind: what guides every agent is in the owner's");
        }
        $kept = $before === null ? null : $this->book->of($before->ref);
        if ($kept !== null && $kept->role !== $save->role) {
            return new HasAnotherRole($kept);
        }
        $memory = $this->memory($save, $before);
        if ($memory instanceof InvalidValue) {
            return $memory;
        }
        $notes = $before === null ? [] : $this->store->notesOf($before->ref);
        $note = $this->note($save, $memory, $notes);
        if ($note instanceof InvalidValue || $note instanceof SeveralNotes) {
            return $note;
        }

        $current = GuidanceText::ofMemory($memory, $note === null ? $notes : [$note]);
        $problem = $current->problemAs($save->role);
        if ($problem !== null) {
            return $problem;
        }
        if ($save->role === Role::Skill) {
            $taken = $this->texts->otherSkillCalled($current->name, $memory->ref);
            if ($taken !== null) {
                return new SkillNameTaken($current->name, $taken->memory);
            }
        }

        return new GuidanceToRecord(
            $save->by,
            "save the {$save->role->value} guidance \"{$memory->title}\"",
            [
                ...self::change(Table::Memories, $before?->toRow(), $memory->toRow()),
                ...($note === null ? [] : self::change(Table::Notes, ($notes[0] ?? null)?->toRow(), $note->toRow())),
            ],
            new ListedGuidance(
                $kept ?? Guidance::asked($memory->ref, $save->role, $save->by->maker, $this->clock->now()),
                $current,
            ),
        );
    }

    /** @throws RuntimeException no id can be made */
    private function memory(GuidanceToSave $save, ?Memory $before): Memory|InvalidValue
    {
        $row = $before?->toRow() ?? [
            'mind' => Mind::Owner->value,
            'id' => $this->store->nextId()->asString(),
            'kind' => Kind::Note->value,
            'origin' => $save->origin ?? 'saved as guidance',
            'recorded_at' => Moment::write($this->clock->now()),
            'properties' => [],
            'made_by' => $save->by->maker->value,
        ];
        $given = array_filter(
            ['title' => $save->name, 'applies_when' => $save->appliesWhen, 'why' => $save->why],
            static fn (?string $value): bool => $value !== null,
        );
        $memory = Memory::fromRow([...$row, ...$given]);

        return $memory instanceof InvalidValue && $memory->field === 'title'
            ? new InvalidValue('name', $memory->problem)
            : $memory;
    }

    /**
     * The one note as it will be; null when the text stays.
     *
     * @param list<Note> $notes
     * @throws RuntimeException no id can be made
     */
    private function note(GuidanceToSave $save, Memory $memory, array $notes): Note|InvalidValue|SeveralNotes|null
    {
        if ($save->text === null) {
            return null;
        }
        if (count($notes) > 1) {
            return new SeveralNotes($memory->ref, count($notes));
        }

        return Note::fromRow([
            ...($notes[0] ?? null)?->toRow() ?? [
                'mind' => $memory->ref->mind->value,
                'id' => $this->store->nextId()->asString(),
                'memory_id' => $memory->ref->id->asString(),
                'made_by' => $save->by->maker->value,
                'written_at' => Moment::write($this->clock->now()),
            ],
            'text' => $save->text,
        ]);
    }

    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed> $after
     * @return list<RowChange>
     */
    private static function change(Table $table, ?array $before, array $after): array
    {
        return match (true) {
            $before === null => [RowChange::add($table, $after)],
            $before === $after => [],
            default => [RowChange::update($table, $before, $after)],
        };
    }
}
