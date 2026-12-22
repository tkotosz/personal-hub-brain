<?php

declare(strict_types=1);

namespace App\Application\ChangeNote\Component;

use App\Application\ChangeNote\Data\NoteChange;
use App\Application\Shared\Data\ItemToRecord;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Items;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\ItemRef;
use App\Domain\Memory\Note;

/** The note with its new text; who wrote it and when stay (the change log says who changed it). */
final readonly class Rewrite
{
    public function __construct(private Items $items)
    {
    }

    public function __invoke(NoteChange $change): ItemToRecord|InvalidValue|NotFound|MemoryIsDeleted
    {
        $note = $this->items->note($change->by, $change->note);
        if (!$note instanceof Note) {
            return $note;
        }
        $rewritten = Note::fromRow([...$note->toRow(), 'text' => $change->text]);
        if ($rewritten instanceof InvalidValue) {
            return $rewritten;
        }

        return new ItemToRecord(
            $change->by,
            "change a note on \"{$this->items->titleOf($note->memory())}\"",
            Table::Notes,
            new ItemRef($note->mind, $note->id),
            $note->memory(),
            $note->toRow(),
            $rewritten->toRow(),
        );
    }
}
