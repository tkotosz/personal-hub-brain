<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\AddAlias\Error\AliasTaken;
use App\Application\AnswerProposal\Error\CantRemember;
use App\Application\AnswerProposal\Error\NoSuchChoice;
use App\Application\AnswerProposal\Error\NotHeld;
use App\Application\ApproveGuidance\Error\TextChanged;
use App\Application\ApproveGuidance\Error\TooManyRules;
use App\Application\ChangeMemory\Error\FieldLocked;
use App\Application\DeleteMemory\Error\AlreadyDeleted;
use App\Application\LinkMemories\Error\AlreadyLinked;
use App\Application\LinkMemories\Error\LinkToItself;
use App\Application\MergeMemories\Error\BothLed;
use App\Application\MergeMemories\Error\DifferentKinds;
use App\Application\MergeMemories\Error\DifferentMinds;
use App\Application\MergeMemories\Error\KeepTheLed;
use App\Application\MergeMemories\Error\SameMemory;
use App\Application\ProposeMemory\Error\ProposalIdTaken;
use App\Application\RemoveReference\Error\LeadingReference;
use App\Application\RestoreMemory\Error\MergedAway;
use App\Application\RestoreMemory\Error\NotDeleted;
use App\Application\SaveGuidance\Error\HasAnotherRole;
use App\Application\SaveGuidance\Error\SeveralNotes;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Error\OnlyTheOwner;
use App\Application\Shared\Error\ReferenceTaken;
use App\Application\Shared\Error\RuleExists;
use App\Application\Shared\Error\SkillNameTaken;
use App\Application\UndoAction\Error\AlreadyUndone;
use App\Application\UndoAction\Error\UndoBlocked;
use App\Application\UnmergeMemories\Error\MergeTakenBack;
use App\Application\UnmergeMemories\Error\NotAMerge;
use App\Application\VoteOnMemories\Error\CantBeInTheCore;
use App\Application\VoteOnMemories\Error\HasVotes;
use App\Application\VoteOnMemories\Error\NotAVoter;
use App\Domain\ChangeLog\Action;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use App\Domain\Voting\Unfit;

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
        'into' => 'intoId',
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
        |SameMemory|DifferentKinds|DifferentMinds|BothLed|KeepTheLed|NotAMerge|MergeTakenBack
        |ProposalIdTaken|RuleExists|NotHeld|NoSuchChoice|CantRemember|ChangedMeanwhile
        |OnlyTheOwner|HasAnotherRole|SeveralNotes|SkillNameTaken|TextChanged|TooManyRules
        |NotAVoter|CantBeInTheCore|HasVotes $error,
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
                'message' => 'Later actions changed what it changed, point at a memory it made, or added again what it'
                    . ' removed' . ($error->by === [] ? ': only the owner can undo it.' : '; undo them first, newest'
                        . ' first: ' . implode(', ', array_map(
                            static fn (Action $action): string => "{$action->id->asString()} ({$action->reason})",
                            $error->by,
                        )) . '.'),
            ],
            $error instanceof SameMemory => [
                'path' => null,
                'code' => 'SAME_MEMORY',
                'message' => "The memory {$error->memory->asString()} can't be merged into itself.",
            ],
            $error instanceof DifferentKinds => [
                'path' => null,
                'code' => 'DIFFERENT_KINDS',
                'message' => "A {$error->keep->value} and a {$error->merge->value} are two kinds: only two memories"
                    . ' of one kind are merged.',
            ],
            $error instanceof DifferentMinds => [
                'path' => null,
                'code' => 'DIFFERENT_MINDS',
                'message' => "The memories {$error->keep->asString()} and {$error->merge->asString()} are in two"
                    . ' minds: only two memories of one mind are merged.',
            ],
            $error instanceof BothLed => [
                'path' => null,
                'code' => 'BOTH_LED',
                'message' => "Both memories are led by the {$error->service} service: they are two things there,"
                    . ' not one.',
            ],
            $error instanceof KeepTheLed => [
                'path' => null,
                'code' => 'KEEP_THE_LED',
                'message' => "Keep the memory {$error->led->asString()}, which the {$error->service} service leads:"
                    . ' its fields follow the service. Merge the other one into it.',
            ],
            $error instanceof NotAMerge => [
                'path' => null,
                'code' => 'NOT_A_MERGE',
                'message' => "The action {$error->action->asString()} is not a merge of two memories: undo it"
                    . ' instead.',
            ],
            $error instanceof MergeTakenBack => [
                'path' => null,
                'code' => 'ALREADY_TAKEN_BACK',
                'message' => "The merge {$error->merge->asString()} was taken back before (undone or unmerged):"
                    . ' the memory merged away is back.',
            ],
            $error instanceof ProposalIdTaken => [
                'path' => ['input', 'proposalId'],
                'code' => 'PROPOSAL_ID_TAKEN',
                'message' => "The proposal id \"{$error->proposalId}\" was already used with other contents.",
            ],
            $error instanceof RuleExists => [
                'path' => null,
                'code' => 'FILTER_RULE_EXISTS',
                'message' => "A filter rule for the same service, kind, sender and subject exists already:"
                    . " {$error->existing->id->asString()} ({$error->existing->describe()}).",
            ],
            $error instanceof NotHeld => [
                'path' => ['input', 'proposalId'],
                'code' => 'NOT_HELD',
                'message' => "The proposal \"{$error->proposalId}\" is not waiting for an answer: it is"
                    . " {$error->state->value}.",
            ],
            $error instanceof NoSuchChoice => [
                'path' => ['input', 'choice'],
                'code' => 'NO_SUCH_CHOICE',
                'message' => "The proposal has no choice {$error->choice}: it has {$error->choices}, indexes 0 to "
                    . max(0, $error->choices - 1) . '.',
            ],
            $error instanceof CantRemember => [
                'path' => ['input', 'remember'],
                'code' => 'CANT_REMEMBER',
                'message' => "The answer can't be remembered: {$error->reason}.",
            ],
            $error instanceof OnlyTheOwner => [
                'path' => null,
                'code' => 'ONLY_THE_OWNER',
                'message' => 'Only the owner decides what is in force, in the admin app.',
            ],
            $error instanceof HasAnotherRole => [
                'path' => ['input', 'role'],
                'code' => 'HAS_ANOTHER_ROLE',
                'message' => "The memory {$error->guidance->memory->asString()} is saved as"
                    . " {$error->guidance->role->value} guidance already: the owner removes it there first.",
            ],
            $error instanceof SeveralNotes => [
                'path' => ['input', 'text'],
                'code' => 'SEVERAL_NOTES',
                'message' => "The memory {$error->memory->asString()} has {$error->notes} notes, which are its text"
                    . ' together: change them one by one.',
            ],
            $error instanceof SkillNameTaken => [
                'path' => null,
                'code' => 'SKILL_NAME_TAKEN',
                'message' => "Another skill is called \"{$error->name}\": {$error->existing->asString()}.",
            ],
            $error instanceof TextChanged => [
                'path' => ['input', 'digest'],
                'code' => 'TEXT_CHANGED',
                'message' => "The memory {$error->memory->asString()} says something else by now: read it again.",
            ],
            $error instanceof TooManyRules => [
                'path' => null,
                'code' => 'TOO_MANY_RULES',
                'message' => "The rules would be {$error->length} characters together, at most"
                    . " {$error->longest} are allowed: shorten or remove some first.",
            ],
            $error instanceof NotAVoter => [
                'path' => null,
                'code' => 'NOT_A_VOTER',
                'message' => 'Only the owner (in the admin app) and the agents vote on memories.',
            ],
            $error instanceof CantBeInTheCore => [
                'path' => null,
                'code' => 'CANT_BE_IN_THE_CORE',
                'message' => "The memory {$error->memory->asString()} can't be in the core: " . match ($error->why) {
                    Unfit::Guides => 'it is a rule or a skill, loaded when the owner approved it.',
                    Unfit::FromMail => 'it is a mail or was made from one.',
                },
            ],
            $error instanceof HasVotes => [
                'path' => ['input', 'starting'],
                'code' => 'HAS_VOTES',
                'message' => "The memory {$error->memory->asString()} has votes already: vote up or down.",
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
