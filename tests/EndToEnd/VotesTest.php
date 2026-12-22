<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Kernel;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

/** End to end, through the booted kernel: Claude and the owner vote a memory into the core. */
final class VotesTest extends TestCase
{
    public function testVotesBringAMemoryIntoTheCore(): void
    {
        $kernel = TestContainer::kernel();
        $made = self::call($kernel, 'claude', 'mutation { createBrainMemory(input: {kind: NOTE, mind: CLAUDE,'
            . ' title: "Tea is at four", origin: "learned it"}) { memory { id } } }');
        $id = GraphQLCalls::dataAt($made, 'createBrainMemory', 'memory', 'id');

        $opened = self::call($kernel, 'claude', 'mutation($id: ID!) { countBrainMemoryOpening('
            . 'input: {memoryId: $id}) { counted } }', ['id' => $id]);
        self::assertTrue(GraphQLCalls::dataAt($opened, 'countBrainMemoryOpening', 'counted'));
        $vote = 'mutation($id: ID!) { voteOnBrainMemories(input: {votes: [{memoryId: $id, up: true}]}) {'
            . ' counted { score inCore } userErrors { code } } }';
        $claudes = self::call($kernel, 'claude', $vote, ['id' => $id]);
        self::assertSame(1.2, GraphQLCalls::dataAt($claudes, 'voteOnBrainMemories', 'counted', '0', 'score'));
        $owners = self::call($kernel, 'admin-app', $vote, ['id' => $id]);
        self::assertSame(4.2, GraphQLCalls::dataAt($owners, 'voteOnBrainMemories', 'counted', '0', 'score'));
        $someones = self::call($kernel, 'someone', $vote, ['id' => $id]);
        self::assertSame(
            'NOT_A_VOTER',
            GraphQLCalls::dataAt($someones, 'voteOnBrainMemories', 'userErrors', '0', 'code'),
        );

        $core = self::call($kernel, 'claude', '{ brainCore { memories { title } } }');
        self::assertSame('Tea is at four', GraphQLCalls::dataAt($core, 'brainCore', 'memories', '0', 'title'));
    }

    /** @param array<string, mixed> $variables */
    private static function call(Kernel $kernel, string $client, string $query, array $variables = []): mixed
    {
        return Responses::json($kernel->handle(Requests::json(
            '/graphql/admin',
            ['query' => $query, 'variables' => $variables],
        )->withHeader('x-hub-client', $client)));
    }
}
