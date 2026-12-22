<?php

declare(strict_types=1);

namespace App\Application\AddNote\Component;

use App\Application\AddNote\Data\NoteToAdd;
use App\Application\Shared\Data\ItemToRecord;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Memories;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\ItemRef;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Moment;
use App\Domain\Memory\Note;
use Psr\Clock\ClockInterface;

/** The new note, on a memory that is not deleted, written now by whoever asks. */
final readonly class MakeNote
{
    public function __construct(private Memories $memories, private MemoryStore $store, private ClockInterface $clock)
    {
    }

    public function __invoke(NoteToAdd $add): ItemToRecord|InvalidValue|NotFound|MemoryIsDeleted
    {
        $memory = $this->memories->live($add->by, $add->memory);
        if (!$memory instanceof Memory) {
            return $memory;
        }
        $note = Note::fromRow([
            'mind' => $memory->ref->mind->value,
            'id' => $this->store->nextId()->asString(),
            'memory_id' => $memory->ref->id->asString(),
            'text' => $add->text,
            'made_by' => $add->by->maker->value,
            'written_at' => Moment::write($this->clock->now()),
        ]);
        if ($note instanceof InvalidValue) {
            return $note;
        }

        return new ItemToRecord(
            $add->by,
            "add a note to \"{$memory->title}\"",
            Table::Notes,
            new ItemRef($note->mind, $note->id),
            $memory->ref,
            null,
            $note->toRow(),
        );
    }
}
