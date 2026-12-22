<?php

declare(strict_types=1);

namespace App\Application\RemoveNote\Component;

use App\Application\RemoveNote\Data\NoteToRemove;
use App\Application\Shared\Data\ItemToRecord;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Items;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\ItemRef;
use App\Domain\Memory\Note;

/** The note, to remove (the change log keeps its text, so undo brings it back). */
final readonly class Remove
{
    public function __construct(private Items $items)
    {
    }

    public function __invoke(NoteToRemove $remove): ItemToRecord|InvalidValue|NotFound|MemoryIsDeleted
    {
        $note = $this->items->note($remove->by, $remove->note);
        if (!$note instanceof Note) {
            return $note;
        }

        return new ItemToRecord(
            $remove->by,
            "remove a note from \"{$this->items->titleOf($note->memory())}\"",
            Table::Notes,
            new ItemRef($note->mind, $note->id),
            $note->memory(),
            $note->toRow(),
            null,
        );
    }
}
