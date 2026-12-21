<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\CreateMemory\CreateMemory;
use App\Application\CreateMemory\Data\NewMemory;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\Recorded;
use App\Domain\Memory\Maker;
use App\Tests\Support\TestRows;
use PHPUnit\Framework\TestCase;
use Turnout\Testing\StandIn;

/** Port test of `Mutation.createBrainMemory`: who the use case is run by, from the `x-hub-client` header. */
final class CreateBrainMemoryTest extends TestCase
{
    private const string MEMORY = 'owner/00000000-0000-7000-8000-000000000001';
    private const string ACTION = '00000000-0000-7000-8000-000000000009';
    private const string MUTATION = 'mutation { createBrainMemory(input: {kind: NOTE, title: "Water meter",'
        . ' origin: "the owner said so", context: "claude.ai"}) { actionId } }';

    public function testTheClientTheHeaderNamesIsWhoActs(): void
    {
        $stand = StandIn::giving(self::recorded());

        GraphQLPort::send(
            GraphQLPort::query(self::MUTATION, [], ['x-hub-client' => 'claude']),
            [CreateMemory::class => $stand],
        );

        self::assertEquals(
            new NewMemory(new By(Maker::Claude, 'claude.ai'), 'owner', 'note', 'Water meter', 'the owner said so'),
            $stand->received(),
        );
    }

    public function testWithoutTheHeaderTheOwnerActs(): void
    {
        $stand = StandIn::giving(self::recorded());

        GraphQLPort::send(GraphQLPort::query(self::MUTATION), [CreateMemory::class => $stand]);

        $received = $stand->received();
        self::assertInstanceOf(NewMemory::class, $received);
        self::assertEquals(new By(Maker::Owner, 'claude.ai'), $received->by);
    }

    private static function recorded(): Recorded
    {
        return new Recorded(self::MEMORY, TestRows::id(self::ACTION), self::MEMORY);
    }
}
