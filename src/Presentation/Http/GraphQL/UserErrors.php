<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\AddAlias\Error\AliasTaken;
use App\Application\ChangeMemory\Error\FieldLocked;
use App\Application\DeleteMemory\Error\AlreadyDeleted;
use App\Application\LinkMemories\Error\AlreadyLinked;
use App\Application\LinkMemories\Error\LinkToItself;
use App\Application\RemoveReference\Error\LeadingReference;
use App\Application\RestoreMemory\Error\MergedAway;
use App\Application\RestoreMemory\Error\NotDeleted;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Error\ReferenceTaken;
use App\Application\UndoAction\Error\AlreadyUndone;
use App\Application\UndoAction\Error\UndoBlocked;
use App\Domain\ChangeLog\Action;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;

/**
 * The use cases' domain errors as GraphQL `userErrors`: a value that can't be names its input
 * field (`happened_from` → `input.happenedFrom`), the others say what is missing, deleted or
 * changed. Each a code a client can act on and a message a person (or Claude) can read.
 */
final class UserErrors
{
    /** The input fields named otherwise than the domain's field in camelCase: memories named or pointed at. */
    private const array INPUT_FIELDS = [
        'memory' => 'memoryId',
        'origin_memory' => 'originMemoryId',
        'happened_in' => 'happenedInId',
        'recorded_in' => 'recordedInId',
    ];

    private function __construct()
    {
    }

    /** @return list<array{path: list<string>|null, code: string, message: string}> */
    public static function of(
        InvalidValue|NotFound|MemoryIsDeleted|AliasTaken|ReferenceTaken|LeadingReference|LinkToItself
        |AlreadyLinked|FieldLocked|AlreadyDeleted|NotDeleted|MergedAway|AlreadyUndone|UndoBlocked
        |ChangedMeanwhile $error,
    ): array {
        return [match (true) {
            $error instanceof InvalidValue => [
                'path' => ['input', self::inputField($error->field)],
                'code' => 'INVALID_VALUE',
                'message' => self::inputField($error->field) . ' ' . $error->problem,
            ],
            $error instanceof NotFound => [
                'path' => null,
                'code' => 'NOT_FOUND',
                'message' => "There is no {$error->what} {$error->ref}.",
            ],
            $error instanceof MemoryIsDeleted => [
                'path' => null,
                'code' => 'MEMORY_DELETED',
                'message' => "The memory {$error->memory->asString()} is deleted: nothing of it changes until it is"
                    . ' restored.',
            ],
            $error instanceof AliasTaken => [
                'path' => ['input', 'alias'],
                'code' => 'ALIAS_TAKEN',
                'message' => "The memory is already called \"{$error->alias}\" ({$error->existing->asString()}).",
            ],
            // no path: attachBrainFile gives the address as fileId, addBrainReference as address
            $error instanceof ReferenceTaken => [
                'path' => null,
                'code' => 'REFERENCE_TAKEN',
                'message' => "The address {$error->address} is already a reference of the memory"
                    . " {$error->memory->asString()}: an address belongs to one memory at most.",
            ],
            $error instanceof LeadingReference => [
                'path' => null,
                'code' => 'LEADING_REFERENCE',
                'message' => $error->sentence(),
            ],
            $error instanceof LinkToItself => [
                'path' => null,
                'code' => 'LINK_TO_ITSELF',
                'message' => "The memory {$error->memory->asString()} can't be linked to itself.",
            ],
            $error instanceof AlreadyLinked => [
                'path' => null,
                'code' => 'ALREADY_LINKED',
                'message' => "The two memories already have this link: {$error->link->asString()}.",
            ],
            $error instanceof FieldLocked => [
                'path' => null,
                'code' => 'FIELD_LOCKED',
                'message' => $error->sentence(),
            ],
            $error instanceof AlreadyDeleted => [
                'path' => null,
                'code' => 'ALREADY_DELETED',
                'message' => "The memory {$error->memory->asString()} was deleted before.",
            ],
            $error instanceof NotDeleted => [
                'path' => null,
                'code' => 'NOT_DELETED',
                'message' => "The memory {$error->memory->asString()} is not deleted: there is nothing to restore.",
            ],
            $error instanceof MergedAway => [
                'path' => null,
                'code' => 'MERGED_AWAY',
                'message' => "The memory {$error->memory->asString()} was merged into {$error->into->asString()}:"
                    . ' unmerge it instead of restoring it.',
            ],
            $error instanceof AlreadyUndone => [
                'path' => null,
                'code' => 'ALREADY_UNDONE',
                'message' => "The action {$error->action->asString()} was undone before, by {$error->by->asString()}:"
                    . ' undo that to bring it back.',
            ],
            $error instanceof UndoBlocked => [
                'path' => null,
                'code' => 'UNDO_BLOCKED',
                'message' => 'Later actions changed what it changed, or point at a memory it made; undo them first,'
                    . ' newest first: ' . implode(', ', array_map(
                        static fn (Action $action): string => "{$action->id->asString()} ({$action->reason})",
                        $error->by,
                    )) . '.',
            ],
            $error instanceof ChangedMeanwhile => [
                'path' => null,
                'code' => 'CHANGED_MEANWHILE',
                'message' => 'Something it changes was changed meanwhile: read it again and try again.',
            ],
        }];
    }

    /** The input field a domain field is given in: `happened_from` → `happenedFrom`. */
    public static function inputField(string $field): string
    {
        return self::INPUT_FIELDS[$field] ?? lcfirst(str_replace('_', '', ucwords($field, '_')));
    }
}
