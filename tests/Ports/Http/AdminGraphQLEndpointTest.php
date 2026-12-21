<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\ChangeMemory\ChangeMemory;
use App\Application\ChangeMemory\Data\MemoryChanges;
use App\Application\ChangeMemory\Error\FieldLocked;
use App\Application\CreateMemory\CreateMemory;
use App\Application\CreateMemory\Data\NewMemory;
use App\Application\DeleteMemory\Data\MemoryToDelete;
use App\Application\DeleteMemory\DeleteMemory;
use App\Application\DeleteMemory\Error\AlreadyDeleted;
use App\Application\GetMemory\Data\WhichMemory;
use App\Application\GetMemory\GetMemory;
use App\Application\GetMemory\ReadModel\LinkedMemory;
use App\Application\GetMemory\ReadModel\MemoryView;
use App\Application\RestoreMemory\Data\MemoryToRestore;
use App\Application\RestoreMemory\Error\MergedAway;
use App\Application\RestoreMemory\Error\NotDeleted;
use App\Application\RestoreMemory\RestoreMemory;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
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

    public function testTheInputIsTheCommandByTheOwner(): void
    {
        $create = StandIn::giving(new Recorded(self::MEMORY, TestRows::id('00000000-0000-7000-8000-000000000009')));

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
        $create = StandIn::giving(new Recorded(self::MEMORY, null));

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
                new Recorded(self::MEMORY, TestRows::id('00000000-0000-7000-8000-000000000009')),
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
        $change = StandIn::giving(new Recorded(self::MEMORY, TestRows::id('00000000-0000-7000-8000-000000000009')));

        self::send(self::query(
            'mutation($input: ChangeBrainMemoryInput!) { changeBrainMemory(input: $input) { actionId } }',
            ['input' => [
                'id' => self::MEMORY,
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
        $change = StandIn::giving(new Recorded(self::MEMORY, null));

        $answer = self::send(self::query(
            'mutation { changeBrainMemory(input: {id: "' . self::MEMORY . '"}) { actionId userErrors { code } } }',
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
            'mutation { changeBrainMemory(input: {id: "' . self::MEMORY . '", title: "x"}) '
            . '{ memory { id } actionId userErrors { code } } }',
        ), [
            ChangeMemory::class => StandIn::giving(
                new Recorded(self::MEMORY, TestRows::id('00000000-0000-7000-8000-000000000009')),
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
        $delete = StandIn::giving(new Recorded(self::MEMORY, TestRows::id('00000000-0000-7000-8000-000000000009')));
        $restore = StandIn::giving(new Recorded(self::MEMORY, TestRows::id('00000000-0000-7000-8000-000000000008')));

        $deleted = self::send(self::query(
            'mutation { deleteBrainMemory(input: {id: "' . self::MEMORY . '", context: "the phone", reason: "no"}) '
            . '{ actionId userErrors { code } } }',
        ), [DeleteMemory::class => $delete]);
        $restored = self::send(self::query(
            'mutation { restoreBrainMemory(input: {id: "' . self::MEMORY . '"}) { actionId userErrors { code } } }',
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
        $change = 'changeBrainMemory(input: {id: "' . self::MEMORY . '", title: "x"})';
        $delete = 'deleteBrainMemory(input: {id: "' . self::MEMORY . '"})';
        $restore = 'restoreBrainMemory(input: {id: "' . self::MEMORY . '"})';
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
