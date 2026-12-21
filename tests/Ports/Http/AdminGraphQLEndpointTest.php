<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\AddAlias\AddAlias;
use App\Application\AddAlias\Data\AliasToAdd;
use App\Application\AddAlias\Error\AliasTaken;
use App\Application\AddNote\AddNote;
use App\Application\AddNote\Data\NoteToAdd;
use App\Application\ChangeMemory\ChangeMemory;
use App\Application\ChangeMemory\Data\MemoryChanges;
use App\Application\ChangeMemory\Error\FieldLocked;
use App\Application\ChangeNote\ChangeNote;
use App\Application\ChangeNote\Data\NoteChange;
use App\Application\CreateMemory\CreateMemory;
use App\Application\CreateMemory\Data\NewMemory;
use App\Application\DeleteMemory\Data\MemoryToDelete;
use App\Application\DeleteMemory\DeleteMemory;
use App\Application\DeleteMemory\Error\AlreadyDeleted;
use App\Application\GetMemory\Data\WhichMemory;
use App\Application\GetMemory\GetMemory;
use App\Application\GetMemory\ReadModel\LinkedMemory;
use App\Application\GetMemory\ReadModel\MemoryView;
use App\Application\LinkMemories\Data\LinkToMake;
use App\Application\LinkMemories\Error\AlreadyLinked;
use App\Application\LinkMemories\Error\LinkToItself;
use App\Application\LinkMemories\LinkMemories;
use App\Application\RemoveAlias\Data\AliasToRemove;
use App\Application\RemoveAlias\RemoveAlias;
use App\Application\RemoveNote\Data\NoteToRemove;
use App\Application\RemoveNote\RemoveNote;
use App\Application\RestoreMemory\Data\MemoryToRestore;
use App\Application\RestoreMemory\Error\MergedAway;
use App\Application\RestoreMemory\Error\NotDeleted;
use App\Application\RestoreMemory\RestoreMemory;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\UnlinkMemories\Data\LinkToRemove;
use App\Application\UnlinkMemories\UnlinkMemories;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\ItemRef;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Link;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\Mind;
use App\Domain\Memory\Note;
use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Tests\Support\TestRows;
use App\Tests\TestContainer;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/**
 * A port test: the GraphQL endpoint on requests, stand-ins in place of its use cases. It checks
 * the endpoint's own work: the GraphQL request read, the arguments made into the use cases'
 * commands, and each result and error answered in GraphQL's shape (user errors, GraphQL errors).
 */
final class AdminGraphQLEndpointTest extends TestCase
{
    private const string MEMORY = 'owner/00000000-0000-7000-8000-000000000001';
    private const string PLACE = 'owner/00000000-0000-7000-8000-000000000002';
    private const string NOTE = 'owner/00000000-0000-7000-8000-000000000003';
    private const string LINK = 'owner/00000000-0000-7000-8000-000000000004';
    private const string ALIAS = 'owner/00000000-0000-7000-8000-000000000005';

    public function testTheInputIsTheCommandByTheOwner(): void
    {
        $create = StandIn::giving(
            new Recorded(self::MEMORY, TestRows::id('00000000-0000-7000-8000-000000000009'), self::MEMORY),
        );

        self::send(self::query(
            'mutation($input: CreateBrainMemoryInput!) { createBrainMemory(input: $input) { actionId } }',
            ['input' => [
                'mind' => 'CLAUDE',
                'kind' => 'ACTIVITY',
                'title' => 'Evening ride',
                'origin' => 'experienced it',
                'happenedFrom' => '2026-12-20T17:00:00+01:00',
                'happenedInId' => self::PLACE,
                'happenedShape' => ['type' => 'Point', 'coordinates' => [19.04, 47.5]],
                'properties' => ['sport' => 'cycling'],
                'context' => 'the phone',
                'reason' => 'logged by hand',
            ]],
        ), [CreateMemory::class => $create]);

        self::assertEquals(new NewMemory(
            new By(Maker::Owner, 'the phone', 'logged by hand'),
            'claude',
            'activity',
            'Evening ride',
            'experienced it',
            happenedFrom: '2026-12-20T17:00:00+01:00',
            happenedIn: self::PLACE,
            happenedShape: '{"type":"Point","coordinates":[19.04,47.5]}',
            properties: ['sport' => 'cycling'],
        ), $create->received());
    }

    public function testTheMindIsTheOwnersUnlessSaid(): void
    {
        $create = StandIn::giving(new Recorded(self::MEMORY, null, self::MEMORY));

        self::send(self::query(
            'mutation { createBrainMemory(input: {kind: NOTE, title: "Water meter", origin: "read it"}) { actionId } }',
        ), [CreateMemory::class => $create]);

        self::assertEquals(
            new NewMemory(new By(Maker::Owner), 'owner', 'note', 'Water meter', 'read it'),
            $create->received(),
        );
    }

    public function testTheMemoryMadeIsReadWithTheActionToUndoItBy(): void
    {
        $get = StandIn::giving(self::view());

        $answer = self::send(self::query(
            'mutation { createBrainMemory(input: {kind: NOTE, title: "Water meter", origin: "read it"}) '
            . '{ memory { id title } actionId userErrors { code } } }',
        ), [
            CreateMemory::class => StandIn::giving(
                new Recorded(self::MEMORY, TestRows::id('00000000-0000-7000-8000-000000000009'), self::MEMORY),
            ),
            GetMemory::class => $get,
        ]);

        self::assertEquals(new WhichMemory(self::MEMORY), $get->received());
        self::assertSame(['data' => ['createBrainMemory' => [
            'memory' => ['id' => self::MEMORY, 'title' => 'Vízóra leolvasás, Örs vezér tere'],
            'actionId' => '00000000-0000-7000-8000-000000000009',
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    /** @return iterable<string, array{object, array<string, mixed>}> */
    public static function refusals(): iterable
    {
        yield 'a value that cannot be' => [
            new InvalidValue('happened_from', '"yesterday" is not a date and time in ISO 8601'),
            [
                'path' => ['input', 'happenedFrom'],
                'code' => 'INVALID_VALUE',
                'message' => 'happenedFrom "yesterday" is not a date and time in ISO 8601',
            ],
        ];
        yield 'a memory pointed at, named otherwise' => [
            new InvalidValue('happened_in', 'is not a memory: mind/id, as owner/<id>'),
            [
                'path' => ['input', 'happenedInId'],
                'code' => 'INVALID_VALUE',
                'message' => 'happenedInId is not a memory: mind/id, as owner/<id>',
            ],
        ];
        yield 'a memory that is not there' => [
            new NotFound('memory', self::PLACE),
            ['path' => null, 'code' => 'NOT_FOUND', 'message' => 'There is no memory ' . self::PLACE . '.'],
        ];
        yield 'a deleted memory' => [
            new MemoryIsDeleted(self::ref(self::PLACE)),
            [
                'path' => null,
                'code' => 'MEMORY_DELETED',
                'message' => 'The memory ' . self::PLACE . ' is deleted: nothing of it changes until it is restored.',
            ],
        ];
        yield 'a row changed meanwhile' => [
            new ChangedMeanwhile([]),
            [
                'path' => null,
                'code' => 'CHANGED_MEANWHILE',
                'message' => 'Something it changes was changed meanwhile: read it again and try again.',
            ],
        ];
    }

    /** @param array<string, mixed> $userError */
    #[DataProvider('refusals')]
    public function testARefusalIsAUserError(object $refusal, array $userError): void
    {
        $answer = self::send(self::query(
            'mutation { createBrainMemory(input: {kind: NOTE, title: "x", origin: "y"}) '
            . '{ memory { id } actionId userErrors { path code message } } }',
        ), [CreateMemory::class => StandIn::giving($refusal)]);

        self::assertSame(['data' => ['createBrainMemory' => [
            'memory' => null,
            'actionId' => null,
            'userErrors' => [$userError],
        ]]], Responses::json($answer));
    }

    // W4: changeBrainMemory, deleteBrainMemory, restoreBrainMemory

    public function testAFieldLeftOutStaysAndOneGivenAsNullIsEmptied(): void
    {
        $change = StandIn::giving(
            new Recorded(self::MEMORY, TestRows::id('00000000-0000-7000-8000-000000000009'), self::MEMORY),
        );

        self::send(self::query(
            'mutation($input: ChangeBrainMemoryInput!) { changeBrainMemory(input: $input) { actionId } }',
            ['input' => [
                'memoryId' => self::MEMORY,
                'title' => 'New title',
                'why' => null,
                'appliesWhen' => 'on rainy days',
                'happenedInId' => null,
                'happenedShape' => ['type' => 'Point', 'coordinates' => [19.04, 47.5]],
                'recordedShape' => null,
                'properties' => ['sport' => 'cycling'],
                'context' => 'the phone',
                'reason' => 'fixing it',
            ]],
        ), [ChangeMemory::class => $change]);

        self::assertEquals(new MemoryChanges(new By(Maker::Owner, 'the phone', 'fixing it'), self::MEMORY, [
            'title' => 'New title',
            'why' => null,
            'applies_when' => 'on rainy days',
            'happened_in' => null,
            'happened_shape' => '{"type":"Point","coordinates":[19.04,47.5]}',
            'recorded_shape' => null,
            'properties' => ['sport' => 'cycling'],
        ]), $change->received());
    }

    public function testNothingGivenChangesNoField(): void
    {
        $change = StandIn::giving(new Recorded(self::MEMORY, null, self::MEMORY));

        $answer = self::send(self::query(
            'mutation { changeBrainMemory(input: {memoryId: "' . self::MEMORY . '"}) '
            . '{ actionId userErrors { code } } }',
        ), [ChangeMemory::class => $change]);

        self::assertEquals(new MemoryChanges(new By(Maker::Owner), self::MEMORY, []), $change->received());
        self::assertSame(
            ['data' => ['changeBrainMemory' => ['actionId' => null, 'userErrors' => []]]],
            Responses::json($answer),
        );
    }

    public function testTheMemoryChangedIsReadWithTheActionToUndoItBy(): void
    {
        $get = StandIn::giving(self::view());

        $answer = self::send(self::query(
            'mutation { changeBrainMemory(input: {memoryId: "' . self::MEMORY . '", title: "x"}) '
            . '{ memory { id } actionId userErrors { code } } }',
        ), [
            ChangeMemory::class => StandIn::giving(
                new Recorded(self::MEMORY, TestRows::id('00000000-0000-7000-8000-000000000009'), self::MEMORY),
            ),
            GetMemory::class => $get,
        ]);

        self::assertEquals(new WhichMemory(self::MEMORY), $get->received());
        self::assertSame(['data' => ['changeBrainMemory' => [
            'memory' => ['id' => self::MEMORY],
            'actionId' => '00000000-0000-7000-8000-000000000009',
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    public function testADeleteAndARestoreAreTheCommandsByTheOwner(): void
    {
        $delete = StandIn::giving(
            new Recorded(self::MEMORY, TestRows::id('00000000-0000-7000-8000-000000000009'), self::MEMORY),
        );
        $restore = StandIn::giving(
            new Recorded(self::MEMORY, TestRows::id('00000000-0000-7000-8000-000000000008'), self::MEMORY),
        );

        $deleted = self::send(self::query(
            'mutation { deleteBrainMemory(input: {memoryId: "' . self::MEMORY . '", context: "the phone",'
            . ' reason: "no"}) { actionId userErrors { code } } }',
        ), [DeleteMemory::class => $delete]);
        $restored = self::send(self::query(
            'mutation { restoreBrainMemory(input: {memoryId: "' . self::MEMORY . '"}) '
            . '{ actionId userErrors { code } } }',
        ), [RestoreMemory::class => $restore]);

        self::assertEquals(
            new MemoryToDelete(new By(Maker::Owner, 'the phone', 'no'), self::MEMORY),
            $delete->received(),
        );
        self::assertEquals(new MemoryToRestore(new By(Maker::Owner), self::MEMORY), $restore->received());
        self::assertSame(['data' => ['deleteBrainMemory' => [
            'actionId' => '00000000-0000-7000-8000-000000000009',
            'userErrors' => [],
        ]]], Responses::json($deleted));
        self::assertSame(['data' => ['restoreBrainMemory' => [
            'actionId' => '00000000-0000-7000-8000-000000000008',
            'userErrors' => [],
        ]]], Responses::json($restored));
    }

    /** @return iterable<string, array{string, class-string, object, array<string, mixed>}> */
    public static function w4Refusals(): iterable
    {
        $change = 'changeBrainMemory(input: {memoryId: "' . self::MEMORY . '", title: "x"})';
        $delete = 'deleteBrainMemory(input: {memoryId: "' . self::MEMORY . '"})';
        $restore = 'restoreBrainMemory(input: {memoryId: "' . self::MEMORY . '"})';
        yield 'a field the leading service fills' => [
            $change,
            ChangeMemory::class,
            new FieldLocked('title', Kind::Activity, 'activities'),
            [
                'path' => null,
                'code' => 'FIELD_LOCKED',
                'message' => "This activity's title follows the activities service: change it there, or add an alias.",
            ],
        ];
        yield 'a change to a deleted memory' => [
            $change,
            ChangeMemory::class,
            new MemoryIsDeleted(self::ref(self::MEMORY)),
            [
                'path' => null,
                'code' => 'MEMORY_DELETED',
                'message' => 'The memory ' . self::MEMORY . ' is deleted: nothing of it changes until it is restored.',
            ],
        ];
        yield 'a memory already deleted' => [
            $delete,
            DeleteMemory::class,
            new AlreadyDeleted(self::ref(self::MEMORY)),
            [
                'path' => null,
                'code' => 'ALREADY_DELETED',
                'message' => 'The memory ' . self::MEMORY . ' was deleted before.',
            ],
        ];
        yield 'a memory not found to delete' => [
            $delete,
            DeleteMemory::class,
            new NotFound('memory', self::MEMORY),
            ['path' => null, 'code' => 'NOT_FOUND', 'message' => 'There is no memory ' . self::MEMORY . '.'],
        ];
        yield 'a memory that is not deleted' => [
            $restore,
            RestoreMemory::class,
            new NotDeleted(self::ref(self::MEMORY)),
            [
                'path' => null,
                'code' => 'NOT_DELETED',
                'message' => 'The memory ' . self::MEMORY . ' is not deleted: there is nothing to restore.',
            ],
        ];
        yield 'a memory merged away' => [
            $restore,
            RestoreMemory::class,
            new MergedAway(self::ref(self::MEMORY), self::ref(self::PLACE)),
            [
                'path' => null,
                'code' => 'MERGED_AWAY',
                'message' => 'The memory ' . self::MEMORY . ' was merged into ' . self::PLACE
                    . ': unmerge it instead of restoring it.',
            ],
        ];
        yield 'a value that cannot be, in a change' => [
            $change,
            ChangeMemory::class,
            new InvalidValue('title', 'is empty'),
            ['path' => ['input', 'title'], 'code' => 'INVALID_VALUE', 'message' => 'title is empty'],
        ];
    }

    /**
     * @param class-string $useCase
     * @param array<string, mixed> $userError
     */
    #[DataProvider('w4Refusals')]
    public function testARefusalOfW4sMutationsIsAUserError(
        string $field,
        string $useCase,
        object $refusal,
        array $userError,
    ): void {
        $answer = self::send(self::query(
            "mutation { {$field} { memory { id } actionId userErrors { path code message } } }",
        ), [$useCase => StandIn::giving($refusal)]);

        self::assertSame(['data' => [strstr($field, '(', true) => [
            'memory' => null,
            'actionId' => null,
            'userErrors' => [$userError],
        ]]], Responses::json($answer));
    }

    // W1: addBrainNote, changeBrainNote, removeBrainNote

    public function testAddingANoteIsTheCommandByTheOwner(): void
    {
        $add = StandIn::giving(new Recorded(self::NOTE, null, self::MEMORY));

        self::send(self::query(
            'mutation($input: AddBrainNoteInput!) { addBrainNote(input: $input) { actionId } }',
            ['input' => [
                'memoryId' => self::MEMORY,
                'text' => '123.45 m3',
                'context' => 'the phone',
                'reason' => 'read',
            ]],
        ), [AddNote::class => $add]);

        self::assertEquals(
            new NoteToAdd(new By(Maker::Owner, 'the phone', 'read'), self::MEMORY, '123.45 m3'),
            $add->received(),
        );
    }

    public function testChangingANoteIsTheCommandByTheOwner(): void
    {
        $change = StandIn::giving(new Recorded(self::NOTE, null, self::MEMORY));

        self::send(self::query(
            'mutation { changeBrainNote(input: {noteId: "' . self::NOTE . '", text: "123.54 m3"}) { actionId } }',
        ), [ChangeNote::class => $change]);

        self::assertEquals(new NoteChange(new By(Maker::Owner), self::NOTE, '123.54 m3'), $change->received());
    }

    public function testRemovingANoteIsTheCommandByTheOwner(): void
    {
        $remove = StandIn::giving(new Recorded(self::NOTE, null, self::MEMORY));

        self::send(self::query(
            'mutation { removeBrainNote(input: {noteId: "' . self::NOTE . '", reason: "wrong"}) { actionId } }',
        ), [RemoveNote::class => $remove]);

        self::assertEquals(new NoteToRemove(new By(Maker::Owner, null, 'wrong'), self::NOTE), $remove->received());
    }

    /** @return iterable<string, array{string, string, class-string}> */
    public static function noteMutations(): iterable
    {
        yield 'add' => [
            'addBrainNote(input: {memoryId: "' . self::MEMORY . '", text: "x"})',
            'addBrainNote',
            AddNote::class,
        ];
        yield 'change' => [
            'changeBrainNote(input: {noteId: "' . self::NOTE . '", text: "x"})',
            'changeBrainNote',
            ChangeNote::class,
        ];
        yield 'remove' => [
            'removeBrainNote(input: {noteId: "' . self::NOTE . '"})',
            'removeBrainNote',
            RemoveNote::class,
        ];
    }

    /** @param class-string $useCase */
    #[DataProvider('noteMutations')]
    public function testTheMemoryOfANoteChangedIsReadWithTheActionToUndoItBy(
        string $field,
        string $name,
        string $useCase,
    ): void {
        $get = StandIn::giving(self::view());

        $answer = self::send(self::query(
            "mutation { {$field} { memory { id } actionId userErrors { code } } }",
        ), [
            $useCase => StandIn::giving(
                new Recorded(self::NOTE, TestRows::id('00000000-0000-7000-8000-000000000009'), self::MEMORY),
            ),
            GetMemory::class => $get,
        ]);

        self::assertEquals(new WhichMemory(self::MEMORY), $get->received());
        self::assertSame(['data' => [$name => [
            'memory' => ['id' => self::MEMORY],
            'actionId' => '00000000-0000-7000-8000-000000000009',
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    /** @return iterable<string, array{object, array<string, mixed>}> */
    public static function noteRefusals(): iterable
    {
        yield 'a note without text' => [
            new InvalidValue('text', 'is empty'),
            ['path' => ['input', 'text'], 'code' => 'INVALID_VALUE', 'message' => 'text is empty'],
        ];
        yield 'a note that is not there' => [
            new NotFound('note', self::NOTE),
            ['path' => null, 'code' => 'NOT_FOUND', 'message' => 'There is no note ' . self::NOTE . '.'],
        ];
        yield 'a deleted memory' => [
            new MemoryIsDeleted(self::ref(self::MEMORY)),
            [
                'path' => null,
                'code' => 'MEMORY_DELETED',
                'message' => 'The memory ' . self::MEMORY . ' is deleted: nothing of it changes until it is restored.',
            ],
        ];
        yield 'a row changed meanwhile' => [
            new ChangedMeanwhile([]),
            [
                'path' => null,
                'code' => 'CHANGED_MEANWHILE',
                'message' => 'Something it changes was changed meanwhile: read it again and try again.',
            ],
        ];
    }

    /** @return iterable<string, array{string, string, class-string, object, array<string, mixed>}> */
    public static function noteRefusalsOfEach(): iterable
    {
        foreach (self::noteMutations() as $mutation => [$field, $name, $useCase]) {
            foreach (self::noteRefusals() as $refusal => [$error, $userError]) {
                yield "{$mutation}: {$refusal}" => [$field, $name, $useCase, $error, $userError];
            }
        }
    }

    /**
     * @param class-string $useCase
     * @param array<string, mixed> $userError
     */
    #[DataProvider('noteRefusalsOfEach')]
    public function testARefusalOfANoteMutationIsAUserError(
        string $field,
        string $name,
        string $useCase,
        object $refusal,
        array $userError,
    ): void {
        $answer = self::send(self::query(
            "mutation { {$field} { memory { id } actionId userErrors { path code message } } }",
        ), [$useCase => StandIn::giving($refusal)]);

        self::assertSame(['data' => [$name => [
            'memory' => null,
            'actionId' => null,
            'userErrors' => [$userError],
        ]]], Responses::json($answer));
    }

    public function testANoteStoreThatIsDownIsAGraphQLError(): void
    {
        $answer = self::send(
            self::query('mutation { removeBrainNote(input: {noteId: "' . self::NOTE . '"}) { actionId } }'),
            [RemoveNote::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'Remove'))],
        );

        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    // W2: addBrainAlias, removeBrainAlias

    public function testTheAliasInputIsTheCommandByTheOwner(): void
    {
        $add = StandIn::giving(
            new Recorded(self::ALIAS, TestRows::id('00000000-0000-7000-8000-000000000009'), self::MEMORY),
        );

        self::send(self::query(
            'mutation($input: AddBrainAliasInput!) { addBrainAlias(input: $input) { actionId } }',
            ['input' => [
                'memoryId' => self::MEMORY,
                'alias' => 'the Balaton loop',
                'context' => 'the phone',
                'reason' => 'what we call it',
            ]],
        ), [AddAlias::class => $add]);

        self::assertEquals(
            new AliasToAdd(new By(Maker::Owner, 'the phone', 'what we call it'), self::MEMORY, 'the Balaton loop'),
            $add->received(),
        );
    }

    public function testTheMemoryAnAliasWasAddedToIsReadWithTheActionToUndoItBy(): void
    {
        $get = StandIn::giving(self::view());

        $answer = self::send(self::query(
            'mutation { addBrainAlias(input: {memoryId: "' . self::MEMORY . '", alias: "the loop"}) '
            . '{ memory { id } actionId userErrors { code } } }',
        ), [
            AddAlias::class => StandIn::giving(
                new Recorded(self::ALIAS, TestRows::id('00000000-0000-7000-8000-000000000009'), self::MEMORY),
            ),
            GetMemory::class => $get,
        ]);

        self::assertEquals(new WhichMemory(self::MEMORY), $get->received());
        self::assertSame(['data' => ['addBrainAlias' => [
            'memory' => ['id' => self::MEMORY],
            'actionId' => '00000000-0000-7000-8000-000000000009',
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    /** @return iterable<string, array{object, array<string, mixed>}> */
    public static function aliasRefusals(): iterable
    {
        yield 'a name that cannot be' => [
            new InvalidValue('alias', 'is empty'),
            ['path' => ['input', 'alias'], 'code' => 'INVALID_VALUE', 'message' => 'alias is empty'],
        ];
        yield 'a name the memory has' => [
            new AliasTaken('The Balaton Loop', new ItemRef(Mind::Owner, TestRows::id(self::id(self::ALIAS)))),
            [
                'path' => ['input', 'alias'],
                'code' => 'ALIAS_TAKEN',
                'message' => 'The memory is already called "The Balaton Loop" (' . self::ALIAS . ').',
            ],
        ];
        yield 'a memory that is not there' => [
            new NotFound('memory', self::MEMORY),
            ['path' => null, 'code' => 'NOT_FOUND', 'message' => 'There is no memory ' . self::MEMORY . '.'],
        ];
        yield 'a deleted memory' => [
            new MemoryIsDeleted(self::ref(self::MEMORY)),
            [
                'path' => null,
                'code' => 'MEMORY_DELETED',
                'message' => 'The memory ' . self::MEMORY . ' is deleted: nothing of it changes until it is restored.',
            ],
        ];
        yield 'a row changed meanwhile' => [
            new ChangedMeanwhile([]),
            [
                'path' => null,
                'code' => 'CHANGED_MEANWHILE',
                'message' => 'Something it changes was changed meanwhile: read it again and try again.',
            ],
        ];
    }

    /** @param array<string, mixed> $userError */
    #[DataProvider('aliasRefusals')]
    public function testAnAliasRefusalIsAUserError(object $refusal, array $userError): void
    {
        $answer = self::send(self::query(
            'mutation { addBrainAlias(input: {memoryId: "' . self::MEMORY . '", alias: "x"}) '
            . '{ memory { id } actionId userErrors { path code message } } }',
        ), [AddAlias::class => StandIn::giving($refusal)]);

        self::assertSame(['data' => ['addBrainAlias' => [
            'memory' => null,
            'actionId' => null,
            'userErrors' => [$userError],
        ]]], Responses::json($answer));
    }

    public function testTheRemovedAliasIsTheCommandAndTheMemoryItWasOnIsRead(): void
    {
        $remove = StandIn::giving(
            new Recorded(self::ALIAS, TestRows::id('00000000-0000-7000-8000-000000000009'), self::MEMORY),
        );
        $get = StandIn::giving(self::view());

        $answer = self::send(self::query(
            'mutation { removeBrainAlias(input: {aliasId: "' . self::ALIAS . '", context: "the phone"}) '
            . '{ memory { id } actionId userErrors { code } } }',
        ), [RemoveAlias::class => $remove, GetMemory::class => $get]);

        self::assertEquals(new AliasToRemove(new By(Maker::Owner, 'the phone'), self::ALIAS), $remove->received());
        self::assertEquals(new WhichMemory(self::MEMORY), $get->received());
        self::assertSame(['data' => ['removeBrainAlias' => [
            'memory' => ['id' => self::MEMORY],
            'actionId' => '00000000-0000-7000-8000-000000000009',
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    /** @param array<string, mixed> $userError */
    #[DataProvider('aliasRemovalRefusals')]
    public function testARemovalRefusalIsAUserError(object $refusal, array $userError): void
    {
        $answer = self::send(self::query(
            'mutation { removeBrainAlias(input: {aliasId: "' . self::ALIAS . '"}) '
            . '{ memory { id } actionId userErrors { path code message } } }',
        ), [RemoveAlias::class => StandIn::giving($refusal)]);

        self::assertSame(['data' => ['removeBrainAlias' => [
            'memory' => null,
            'actionId' => null,
            'userErrors' => [$userError],
        ]]], Responses::json($answer));
    }

    /** @return iterable<string, array{object, array<string, mixed>}> */
    public static function aliasRemovalRefusals(): iterable
    {
        yield 'an alias that is not there' => [
            new NotFound('alias', self::ALIAS),
            ['path' => null, 'code' => 'NOT_FOUND', 'message' => 'There is no alias ' . self::ALIAS . '.'],
        ];
        yield 'an id that is no alias' => [
            new InvalidValue('alias_id', 'is not a memory: mind/id, as owner/<id>'),
            [
                'path' => ['input', 'aliasId'],
                'code' => 'INVALID_VALUE',
                'message' => 'aliasId is not a memory: mind/id, as owner/<id>',
            ],
        ];
        yield 'a deleted memory' => [
            new MemoryIsDeleted(self::ref(self::MEMORY)),
            [
                'path' => null,
                'code' => 'MEMORY_DELETED',
                'message' => 'The memory ' . self::MEMORY . ' is deleted: nothing of it changes until it is restored.',
            ],
        ];
    }

    // W3: linkBrainMemories, unlinkBrainMemories

    public function testTheLinkInputIsTheCommandByTheOwner(): void
    {
        $link = StandIn::giving(
            new Recorded(self::LINK, TestRows::id('00000000-0000-7000-8000-000000000009'), self::MEMORY),
        );

        self::send(self::query(
            'mutation($input: LinkBrainMemoriesInput!) { linkBrainMemories(input: $input) { actionId } }',
            ['input' => [
                'fromId' => self::MEMORY,
                'toId' => self::PLACE,
                'type' => 'PART_OF',
                'status' => 'PROPOSED',
                'context' => 'the phone',
                'reason' => 'it is part of it',
            ]],
        ), [LinkMemories::class => $link]);

        self::assertEquals(new LinkToMake(
            new By(Maker::Owner, 'the phone', 'it is part of it'),
            self::MEMORY,
            self::PLACE,
            'part_of',
            'proposed',
        ), $link->received());
    }

    public function testALinkIsConfirmedUnlessSaid(): void
    {
        $link = StandIn::giving(new Recorded(self::LINK, null, self::MEMORY));

        self::send(self::query(
            'mutation { linkBrainMemories(input: {fromId: "' . self::MEMORY . '", toId: "' . self::PLACE
            . '", type: ABOUT}) { actionId } }',
        ), [LinkMemories::class => $link]);

        self::assertEquals(
            new LinkToMake(new By(Maker::Owner), self::MEMORY, self::PLACE, 'about', 'confirmed'),
            $link->received(),
        );
    }

    public function testTheMemoryLinkedFromIsReadWithTheActionToUndoItBy(): void
    {
        $get = StandIn::giving(self::view());

        $answer = self::send(self::query(
            'mutation { linkBrainMemories(input: {fromId: "' . self::MEMORY . '", toId: "' . self::PLACE
            . '", type: ABOUT}) { memory { id } actionId userErrors { code } } }',
        ), [
            LinkMemories::class => StandIn::giving(
                new Recorded(self::LINK, TestRows::id('00000000-0000-7000-8000-000000000009'), self::MEMORY),
            ),
            GetMemory::class => $get,
        ]);

        self::assertEquals(new WhichMemory(self::MEMORY), $get->received());
        self::assertSame(['data' => ['linkBrainMemories' => [
            'memory' => ['id' => self::MEMORY],
            'actionId' => '00000000-0000-7000-8000-000000000009',
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    /** @return iterable<string, array{object, array<string, mixed>}> */
    public static function linkRefusals(): iterable
    {
        yield 'a memory that is not there' => [
            new NotFound('memory', self::PLACE),
            ['path' => null, 'code' => 'NOT_FOUND', 'message' => 'There is no memory ' . self::PLACE . '.'],
        ];
        yield 'a deleted memory' => [
            new MemoryIsDeleted(self::ref(self::PLACE)),
            [
                'path' => null,
                'code' => 'MEMORY_DELETED',
                'message' => 'The memory ' . self::PLACE . ' is deleted: nothing of it changes until it is restored.',
            ],
        ];
        yield 'a memory linked to itself' => [
            new LinkToItself(self::ref(self::MEMORY)),
            [
                'path' => null,
                'code' => 'LINK_TO_ITSELF',
                'message' => 'The memory ' . self::MEMORY . " can't be linked to itself.",
            ],
        ];
        yield 'a link that is already there' => [
            new AlreadyLinked(new ItemRef(Mind::Owner, TestRows::id('00000000-0000-7000-8000-000000000004'))),
            [
                'path' => null,
                'code' => 'ALREADY_LINKED',
                'message' => 'The two memories already have this link: owner/00000000-0000-7000-8000-000000000004.',
            ],
        ];
        yield 'a type a merge makes' => [
            new InvalidValue('type', '"merged_into" is made by merging two memories, not by hand'),
            [
                'path' => ['input', 'type'],
                'code' => 'INVALID_VALUE',
                'message' => 'type "merged_into" is made by merging two memories, not by hand',
            ],
        ];
        yield 'a row changed meanwhile' => [
            new ChangedMeanwhile([]),
            [
                'path' => null,
                'code' => 'CHANGED_MEANWHILE',
                'message' => 'Something it changes was changed meanwhile: read it again and try again.',
            ],
        ];
    }

    /** @param array<string, mixed> $userError */
    #[DataProvider('linkRefusals')]
    public function testALinkRefusalIsAUserError(object $refusal, array $userError): void
    {
        $answer = self::send(self::query(
            'mutation { linkBrainMemories(input: {fromId: "' . self::MEMORY . '", toId: "' . self::PLACE
            . '", type: ABOUT}) { memory { id } actionId userErrors { path code message } } }',
        ), [LinkMemories::class => StandIn::giving($refusal)]);

        self::assertSame(['data' => ['linkBrainMemories' => [
            'memory' => null,
            'actionId' => null,
            'userErrors' => [$userError],
        ]]], Responses::json($answer));
    }

    public function testAStoreThatIsDownWhenLinkingIsAGraphQLError(): void
    {
        $answer = self::send(self::query(
            'mutation { linkBrainMemories(input: {fromId: "' . self::MEMORY . '", toId: "' . self::PLACE
            . '", type: ABOUT}) { actionId } }',
        ), [LinkMemories::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'RecordLink'))]);

        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    public function testTheUnlinkInputIsTheCommandByTheOwner(): void
    {
        $unlink = StandIn::giving(
            new Recorded(self::LINK, TestRows::id('00000000-0000-7000-8000-000000000009'), self::MEMORY),
        );
        $get = StandIn::giving(self::view());

        $answer = self::send(self::query(
            'mutation($input: UnlinkBrainMemoriesInput!) { unlinkBrainMemories(input: $input) '
            . '{ memory { id } actionId userErrors { code } } }',
            ['input' => ['linkId' => self::LINK, 'context' => 'the phone', 'reason' => 'it was wrong']],
        ), [UnlinkMemories::class => $unlink, GetMemory::class => $get]);

        self::assertEquals(
            new LinkToRemove(new By(Maker::Owner, 'the phone', 'it was wrong'), self::LINK),
            $unlink->received(),
        );
        self::assertEquals(new WhichMemory(self::MEMORY), $get->received());
        self::assertSame(['data' => ['unlinkBrainMemories' => [
            'memory' => ['id' => self::MEMORY],
            'actionId' => '00000000-0000-7000-8000-000000000009',
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    /** @return iterable<string, array{object, array<string, mixed>}> */
    public static function unlinkRefusals(): iterable
    {
        yield 'a link that is not there' => [
            new NotFound('link', self::LINK),
            ['path' => null, 'code' => 'NOT_FOUND', 'message' => 'There is no link ' . self::LINK . '.'],
        ];
        yield 'an id that is no link' => [
            new InvalidValue('link_id', 'is not a memory: mind/id, as owner/<id>'),
            [
                'path' => ['input', 'linkId'],
                'code' => 'INVALID_VALUE',
                'message' => 'linkId is not a memory: mind/id, as owner/<id>',
            ],
        ];
        yield 'a deleted memory it goes from' => [
            new MemoryIsDeleted(self::ref(self::MEMORY)),
            [
                'path' => null,
                'code' => 'MEMORY_DELETED',
                'message' => 'The memory ' . self::MEMORY . ' is deleted: nothing of it changes until it is restored.',
            ],
        ];
        yield 'a row changed meanwhile' => [
            new ChangedMeanwhile([]),
            [
                'path' => null,
                'code' => 'CHANGED_MEANWHILE',
                'message' => 'Something it changes was changed meanwhile: read it again and try again.',
            ],
        ];
    }

    /** @param array<string, mixed> $userError */
    #[DataProvider('unlinkRefusals')]
    public function testAnUnlinkRefusalIsAUserError(object $refusal, array $userError): void
    {
        $answer = self::send(self::query(
            'mutation { unlinkBrainMemories(input: {linkId: "' . self::LINK . '"}) '
            . '{ memory { id } actionId userErrors { path code message } } }',
        ), [UnlinkMemories::class => StandIn::giving($refusal)]);

        self::assertSame(['data' => ['unlinkBrainMemories' => [
            'memory' => null,
            'actionId' => null,
            'userErrors' => [$userError],
        ]]], Responses::json($answer));
    }

    public function testAMemoryIsReadInTheSchemasShapes(): void
    {
        $get = StandIn::giving(self::view());

        $answer = self::send(self::query(
            '{ brainMemory(id: "' . self::MEMORY . '") { id mind kind title happenedFrom happenedTo'
            . ' happenedIn { id kind title deleted } happenedShape recordedAt properties madeBy deletedAt'
            . ' notes { id text madeBy writtenAt } references { address smallCopy } aliases { name }'
            . ' links { type status outgoing other { id title deleted } }'
            . ' happenedHere { title } happenedHereCount } }',
        ), [GetMemory::class => $get]);

        self::assertEquals(new WhichMemory(self::MEMORY), $get->received());
        self::assertSame(['data' => ['brainMemory' => [
            'id' => self::MEMORY,
            'mind' => 'OWNER',
            'kind' => 'NOTE',
            'title' => 'Vízóra leolvasás, Örs vezér tere',
            'happenedFrom' => '2026-06-01T08:00:00.000Z',
            'happenedTo' => '2026-06-01T09:30:00.250Z',
            'happenedIn' => ['id' => self::PLACE, 'kind' => 'PLACE', 'title' => 'Örs vezér tere', 'deleted' => true],
            'happenedShape' => ['type' => 'LineString', 'coordinates' => [[19.0402, 47.4979], [19.1234567, 47.5]]],
            'recordedAt' => '2026-12-20T10:00:00.000Z',
            'properties' => ['flags' => [true, null, 3], 'meter' => ['reading' => 123.45, 'unit' => 'm³']],
            'madeBy' => 'OWNER',
            'deletedAt' => null,
            'notes' => [[
                'id' => 'owner/00000000-0000-7000-8000-000000000003',
                'text' => 'Checked again: still 123,45.',
                'madeBy' => 'CLAUDE',
                'writtenAt' => '2026-12-20T11:00:00.000Z',
            ]],
            'references' => [],
            'aliases' => [],
            'links' => [[
                'type' => 'PART_OF',
                'status' => 'CONFIRMED',
                'outgoing' => true,
                'other' => ['id' => self::PLACE, 'title' => 'Örs vezér tere', 'deleted' => true],
            ]],
            'happenedHere' => [],
            'happenedHereCount' => 0,
        ]]], Responses::json($answer));
    }

    public function testEmptyPropertiesAreAnObject(): void
    {
        $memory = self::memory(self::MEMORY, ['properties' => []]);

        $answer = self::send(
            self::query('{ brainMemory(id: "' . self::MEMORY . '") { properties } }'),
            [GetMemory::class => StandIn::giving(new MemoryView($memory, [], [], [], [], null, [], 0))],
        );

        self::assertSame('{"data":{"brainMemory":{"properties":{}}}}', (string) $answer->getBody());
    }

    /** @return iterable<string, array{object}> */
    public static function noMemory(): iterable
    {
        yield 'not found' => [new NotFound('memory', self::MEMORY)];
        yield 'an id that is no memory' => [new InvalidValue('memory', 'is not a memory: mind/id, as owner/<id>')];
    }

    #[DataProvider('noMemory')]
    public function testAnIdThatNamesNoMemoryIsNull(object $refusal): void
    {
        $answer = self::send(
            self::query('{ brainMemory(id: "owner/nothing") { id } }'),
            [GetMemory::class => StandIn::giving($refusal)],
        );

        self::assertSame(['data' => ['brainMemory' => null]], Responses::json($answer));
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        $answer = self::send(
            self::query('{ brainMemory(id: "' . self::MEMORY . '") { id } }'),
            [GetMemory::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'FindView'))],
        );

        self::assertSame(200, Responses::status($answer));
        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    public function testABodyThatIsNoGraphQLRequestIs400(): void
    {
        $answer = self::send(Requests::json('/graphql/admin', ['nothing' => 'here']), []);

        self::assertSame(400, Responses::status($answer));
        self::assertSame(
            ['errors' => [['message' => 'Expected a JSON body with a "query" string.']]],
            Responses::json($answer),
        );
    }

    public function testTheSubgraphGivesItsSchemaToTheGateway(): void
    {
        $json = Responses::json(self::send(self::query('{ _service { sdl } }'), []));

        self::assertIsArray($json);
        self::assertIsArray($json['data'] ?? null);
        self::assertIsArray($json['data']['_service'] ?? null);
        self::assertIsString($json['data']['_service']['sdl'] ?? null);
        self::assertStringContainsString('type BrainMemory', $json['data']['_service']['sdl']);
    }

    /** A note with a note, linked to a deleted place it happened in. */
    private static function view(): MemoryView
    {
        $memory = self::memory(
            self::MEMORY,
            ['happened_in_mind' => 'owner', 'happened_in_id' => self::id(self::PLACE)],
        );
        $place = self::memory(self::PLACE, [
            'kind' => 'place',
            'title' => 'Örs vezér tere',
            'deleted_at' => '2026-12-20T12:00:00.000000+00:00',
        ]);
        $note = Note::fromRow(TestRows::note(TestRows::id('00000000-0000-7000-8000-000000000003'), $memory->ref));
        $link = Link::fromRow(TestRows::link(
            TestRows::id('00000000-0000-7000-8000-000000000004'),
            $memory->ref,
            $place->ref,
            ['type' => 'part_of'],
        ));
        if (!$note instanceof Note || !$link instanceof Link) {
            throw new LogicException('Test rows that are not valid');
        }

        return new MemoryView(
            $memory,
            [$note],
            [],
            [],
            [new LinkedMemory($link, true, $place->ref, Kind::Place, $place->title, true)],
            $place,
            [],
            0,
        );
    }

    /** @param array<string, mixed> $with */
    private static function memory(string $ref, array $with = []): Memory
    {
        $memory = Memory::fromRow(TestRows::memory(TestRows::id(self::id($ref)), Mind::Owner, $with));

        return $memory instanceof Memory ? $memory : throw new LogicException("{$memory->field} {$memory->problem}");
    }

    private static function ref(string $ref): MemoryRef
    {
        $made = MemoryRef::from($ref);

        return $made instanceof MemoryRef ? $made : throw new LogicException("{$ref} is no memory");
    }

    private static function id(string $ref): string
    {
        return substr($ref, strlen('owner/'));
    }

    /** @param array<string, mixed> $variables */
    private static function query(string $query, array $variables = []): ServerRequestInterface
    {
        return Requests::json('/graphql/admin', ['query' => $query, 'variables' => $variables]);
    }

    /** @param array<class-string, StandIn> $standIns */
    private static function send(ServerRequestInterface $request, array $standIns): ResponseInterface
    {
        // the resolvers run the use cases through the container's Pipelines: the stand-ins go there
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with($standIns),
        ]);
        $endpoint = $container->get(Pipelines::class)->resolve(AdminGraphQLEndpoint::class);
        $answer = $endpoint($request);
        if (!$answer instanceof ResponseInterface) {
            throw new LogicException('The endpoint did not answer the request');
        }

        return $answer;
    }
}
