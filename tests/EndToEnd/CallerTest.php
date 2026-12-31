<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Tests\TestContainer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

/** End to end, through the booted kernel: the `x-hub-client` header says whose hand the action is. */
final class CallerTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function clients(): iterable
    {
        yield 'claude' => ['claude', 'CLAUDE'];
        yield 'chatgpt' => ['chatgpt', 'CHATGPT'];
        yield 'gemini' => ['gemini', 'GEMINI'];
        yield 'muse' => ['muse', 'MUSE'];
        yield 'automations' => ['automations', 'AUTOMATIONS'];
        yield 'the admin app' => ['admin-app', 'OWNER'];
    }

    #[DataProvider('clients')]
    public function testTheActionIsMadeByTheClientTheHeaderNames(string $client, string $madeBy): void
    {
        $kernel = TestContainer::kernel();

        $made = Responses::json($kernel->handle(Requests::json('/graphql/admin', [
            'query' => 'mutation { createBrainMemory(input: {kind: NOTE, title: "Water meter",'
                . ' origin: "someone said so"}) { actionId memory { madeBy } } }',
        ])->withHeader('x-hub-client', $client)));

        self::assertSame($madeBy, GraphQLCalls::dataAt($made, 'createBrainMemory', 'memory', 'madeBy'));
        $actions = GraphQLCalls::graphql($kernel, '{ brainActions(first: 1) { nodes { id madeBy } } }');
        self::assertSame(
            GraphQLCalls::dataAt($made, 'createBrainMemory', 'actionId'),
            GraphQLCalls::dataAt($actions, 'brainActions', 'nodes', '0', 'id'),
        );
        self::assertSame($madeBy, GraphQLCalls::dataAt($actions, 'brainActions', 'nodes', '0', 'madeBy'));
    }
}
