<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\CountOpening\CountOpening;
use App\Application\CountOpening\Data\MemoryOpened;
use App\Application\CountOpening\Data\OpeningSeen;
use App\Application\Shared\Data\By;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** Port test of `Mutation.countBrainMemoryOpening`: whose opening it is, and whether it counted. */
final class CountBrainMemoryOpeningMutationTest extends TestCase
{
    private const string ID = 'owner/00000000-0000-7000-8000-000000000001';
    private const string MUTATION = 'mutation($input: CountBrainMemoryOpeningInput!) {'
        . ' countBrainMemoryOpening(input: $input) { counted userErrors { path code message } } }';

    /** @return iterable<string, array{array<string, string>, Maker}> */
    public static function clients(): iterable
    {
        yield 'claude' => [['x-hub-client' => 'claude'], Maker::Claude];
        yield 'chatgpt' => [['x-hub-client' => 'chatgpt'], Maker::ChatGpt];
        yield 'gemini' => [['x-hub-client' => 'gemini'], Maker::Gemini];
        yield 'muse' => [['x-hub-client' => 'muse'], Maker::Muse];
        yield 'the admin app' => [['x-hub-client' => 'admin-app'], Maker::Owner];
        yield 'none named' => [[], Maker::System];
    }

    /** @param array<string, string> $headers */
    #[DataProvider('clients')]
    public function testTheOpeningIsTheCallers(array $headers, Maker $maker): void
    {
        $stand = StandIn::giving(new OpeningSeen(true));

        GraphQLPort::send(
            GraphQLPort::query(self::MUTATION, ['input' => ['memoryId' => self::ID]], $headers),
            [CountOpening::class => $stand],
        );

        self::assertEquals(new MemoryOpened(new By($maker), self::ID), $stand->received());
    }

    /** @return iterable<string, array{object, bool, list<array<string, mixed>>}> */
    public static function answers(): iterable
    {
        $id = self::ID;
        yield 'it counts' => [new OpeningSeen(true), true, []];
        yield 'it does not count' => [new OpeningSeen(false), false, []];
        yield 'no id' => [new InvalidValue('memory', 'is not a memory'), false, [
            ['path' => ['input', 'memoryId'], 'code' => 'INVALID_VALUE', 'message' => 'memoryId is not a memory'],
        ]];
        yield 'no memory' => [new NotFound('memory', $id), false, [
            ['path' => null, 'code' => 'NOT_FOUND', 'message' => "There is no memory {$id}."],
        ]];
        yield 'a deleted memory' => [new MemoryIsDeleted(GraphQLPort::ref($id)), false, [[
            'path' => null,
            'code' => 'MEMORY_DELETED',
            'message' => "The memory {$id} is deleted: nothing of it changes until it is restored.",
        ]]];
    }

    /** @param list<array<string, mixed>> $userErrors */
    #[DataProvider('answers')]
    public function testWhetherItCountedIsAnswered(object $given, bool $counted, array $userErrors): void
    {
        self::assertSame(
            ['data' => ['countBrainMemoryOpening' => ['counted' => $counted, 'userErrors' => $userErrors]]],
            self::answer($given),
        );
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        $json = self::answer(new BrokenPipe(new RuntimeException('down'), 'CountOpening'));

        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    private static function answer(object $given): mixed
    {
        return Responses::json(GraphQLPort::send(
            GraphQLPort::query(self::MUTATION, ['input' => ['memoryId' => self::ID]]),
            [CountOpening::class => StandIn::giving($given)],
        ));
    }
}
