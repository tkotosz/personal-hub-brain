<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\AddAlias\Error\AliasTaken;
use App\Application\LinkMemories\Error\AlreadyLinked;
use App\Application\LinkMemories\Error\LinkToItself;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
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
        InvalidValue|NotFound|MemoryIsDeleted|AliasTaken|LinkToItself|AlreadyLinked|ChangedMeanwhile $error,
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
