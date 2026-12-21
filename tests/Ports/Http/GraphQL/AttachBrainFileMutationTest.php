<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\AttachFile\AttachFile;
use App\Application\AttachFile\Data\FileToAttach;
use App\Application\GetMemory\Data\WhichMemory;
use App\Application\GetMemory\GetMemory;
use App\Application\GetMemory\ReadModel\MemoryView;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Error\ReferenceTaken;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use App\Tests\Support\TestRows;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** Port test of `Mutation.attachBrainFile`: the input made into AttachFile's command, the answers. */
final class AttachBrainFileMutationTest extends TestCase
{
    private const string MEMORY = 'owner/00000000-0000-7000-8000-000000000001';
    private const string REFERENCE = 'owner/00000000-0000-7000-8000-000000000006';
    private const string FILE = '0194a000-0000-7000-8000-000000000031';
    private const string ACTION = '00000000-0000-7000-8000-000000000009';

    public function testTheInputIsTheCommandByTheOwner(): void
    {
        $stand = StandIn::giving(self::recorded());

        GraphQLPort::send(GraphQLPort::query(
            'mutation($input: AttachBrainFileInput!) { attachBrainFile(input: $input) '
            . '{ actionId } }',
            ['input' => [
                'memoryId' => self::MEMORY,
                'fileId' => self::FILE,
                'path' => 'brain/note/m1/policy.pdf',
                'name' => 'policy.pdf',
                'mediaType' => 'application/pdf',
                'size' => 48213,
                'context' => 'the phone',
                'reason' => 'the policy',
            ]],
        ), [AttachFile::class => $stand]);

        self::assertEquals(new FileToAttach(
            new By(Maker::Owner, 'the phone', 'the policy'),
            self::MEMORY,
            self::FILE,
            'brain/note/m1/policy.pdf',
            'policy.pdf',
            'application/pdf',
            48213,
        ), $stand->received());
    }

    public function testTheMemoryIsReadWithTheActionToUndoItBy(): void
    {
        $get = StandIn::giving(self::view());

        $answer = GraphQLPort::send(GraphQLPort::query(
            'mutation($input: AttachBrainFileInput!) { attachBrainFile(input: $input) '
            . '{ memory { id } actionId userErrors { code } } }',
            ['input' => [
                'memoryId' => self::MEMORY,
                'fileId' => self::FILE,
                'path' => 'brain/note/m1/policy.pdf',
                'name' => 'policy.pdf',
                'mediaType' => 'application/pdf',
                'size' => 48213,
                'context' => 'the phone',
                'reason' => 'the policy',
            ]],
        ), [AttachFile::class => StandIn::giving(self::recorded()), GetMemory::class => $get]);

        self::assertEquals(new WhichMemory(self::MEMORY), $get->received());
        self::assertSame(['data' => ['attachBrainFile' => [
            'memory' => ['id' => self::MEMORY],
            'actionId' => self::ACTION,
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    /** @return iterable<string, array{object, array<string, mixed>}> */
    public static function refusals(): iterable
    {
        yield 'a value that cannot be' => [
            new InvalidValue('path', 'is not a path: names joined by /'),
            [
                'path' => ['input', 'path'],
                'code' => 'INVALID_VALUE',
                'message' => 'path is not a path: names joined by /',
            ],
        ];
        yield 'something that is not there' => [
            new NotFound('reference', self::REFERENCE),
            ['path' => null, 'code' => 'NOT_FOUND', 'message' => 'There is no reference ' . self::REFERENCE . '.'],
        ];
        yield 'a deleted memory' => [
            new MemoryIsDeleted(GraphQLPort::ref(self::MEMORY)),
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
        yield 'a file id that is no UUID' => [
            new InvalidValue('file_id', 'is not a UUID'),
            ['path' => ['input', 'fileId'], 'code' => 'INVALID_VALUE', 'message' => 'fileId is not a UUID'],
        ];
        yield 'a file another memory has' => [
            new ReferenceTaken('hub://files/0194a000-0000-7000-8000-000000000031', GraphQLPort::ref(self::MEMORY)),
            [
                'path' => ['input', 'address'],
                'code' => 'REFERENCE_TAKEN',
                'message' => 'The address hub://files/0194a000-0000-7000-8000-000000000031 is already a reference of'
                    . ' the memory ' . self::MEMORY . ': an address belongs to one memory at most.',
            ],
        ];
    }

    /** @param array<string, mixed> $userError */
    #[DataProvider('refusals')]
    public function testARefusalIsAUserError(object $refusal, array $userError): void
    {
        $answer = GraphQLPort::send(GraphQLPort::query(
            'mutation($input: AttachBrainFileInput!) { attachBrainFile(input: $input) '
            . '{ memory { id } actionId userErrors { path code message } } }',
            ['input' => [
                'memoryId' => self::MEMORY,
                'fileId' => self::FILE,
                'path' => 'brain/note/m1/policy.pdf',
                'name' => 'policy.pdf',
                'mediaType' => 'application/pdf',
                'size' => 48213,
                'context' => 'the phone',
                'reason' => 'the policy',
            ]],
        ), [AttachFile::class => StandIn::giving($refusal)]);

        self::assertSame(['data' => ['attachBrainFile' => [
            'memory' => null,
            'actionId' => null,
            'userErrors' => [$userError],
        ]]], Responses::json($answer));
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        $answer = GraphQLPort::send(GraphQLPort::query(
            'mutation($input: AttachBrainFileInput!) { attachBrainFile(input: $input) '
            . '{ actionId } }',
            ['input' => [
                'memoryId' => self::MEMORY,
                'fileId' => self::FILE,
                'path' => 'brain/note/m1/policy.pdf',
                'name' => 'policy.pdf',
                'mediaType' => 'application/pdf',
                'size' => 48213,
                'context' => 'the phone',
                'reason' => 'the policy',
            ]],
        ), [AttachFile::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'AttachFile'))]);

        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    public function testTheMediaTypeAndSizeAreOptional(): void
    {
        $stand = StandIn::giving(self::recorded());

        GraphQLPort::send(GraphQLPort::query(
            'mutation { attachBrainFile(input: {memoryId: "' . self::MEMORY . '", fileId: "' . self::FILE . '", '
            . 'path: "a/b.txt", name: "b.txt"}) { actionId } }',
        ), [AttachFile::class => $stand]);

        self::assertEquals(
            new FileToAttach(new By(Maker::Owner), self::MEMORY, self::FILE, 'a/b.txt', 'b.txt'),
            $stand->received(),
        );
    }

    private static function recorded(): Recorded
    {
        return new Recorded(self::REFERENCE, TestRows::id(self::ACTION), self::MEMORY);
    }

    private static function view(): MemoryView
    {
        return new MemoryView(GraphQLPort::memory(self::MEMORY), [], [], [], [], null, [], 0);
    }
}
