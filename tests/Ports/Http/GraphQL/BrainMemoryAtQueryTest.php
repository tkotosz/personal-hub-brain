<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\FindByAddress\Data\WhichAddress;
use App\Application\FindByAddress\FindByAddress;
use App\Application\GetMemory\ReadModel\MemoryView;
use App\Application\Shared\Error\NotFound;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Memory;
use App\Tests\Support\TestRows;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** Port tests of `brainMemoryAt`: the address as the command, the memory in the schema's shape, null for none. */
final class BrainMemoryAtQueryTest extends TestCase
{
    private const string MEMORY = '00000000-0000-7000-8000-000000000001';
    private const string ADDRESS = 'https://example.com/tiles';
    private const string QUERY = '{ brainMemoryAt(address: "' . self::ADDRESS . '") { id kind title } }';

    public function testTheMemoryAtTheAddressIsRead(): void
    {
        $memory = Memory::fromRow(TestRows::memory(TestRows::id(self::MEMORY), with: [
            'kind' => 'bookmark',
            'title' => 'Tile maps',
        ]));
        self::assertInstanceOf(Memory::class, $memory);
        $find = StandIn::giving(new MemoryView($memory, [], [], [], [], null, [], 0));

        $answer = GraphQLPort::send(GraphQLPort::query(self::QUERY), [FindByAddress::class => $find]);

        self::assertEquals(new WhichAddress(Maker::Owner, self::ADDRESS), $find->received());
        self::assertSame(
            ['data' => ['brainMemoryAt' => [
                'id' => 'owner/' . self::MEMORY,
                'kind' => 'BOOKMARK',
                'title' => 'Tile maps',
            ]]],
            Responses::json($answer),
        );
    }

    /** @return iterable<string, array{object}> */
    public static function none(): iterable
    {
        yield 'no memory has it' => [new NotFound('reference', self::ADDRESS)];
        yield 'a memory that cannot be named' => [new InvalidValue('memory', 'is not a memory')];
    }

    #[DataProvider('none')]
    public function testAnAddressNoMemoryHasIsNull(object $refusal): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::QUERY),
            [FindByAddress::class => StandIn::giving($refusal)],
        );

        self::assertSame(['data' => ['brainMemoryAt' => null]], Responses::json($answer));
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::QUERY),
            [FindByAddress::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'MemoryAt'))],
        );

        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }
}
