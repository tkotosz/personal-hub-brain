<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Kernel;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

/**
 * End to end, a few on purpose: the service booted as `public/index.php` boots it, its middleware
 * included, on the test container's stores; the contract's endpoints answered, and a memory made
 * and read back through GraphQL. The rules are the features', the answers the port tests'.
 */
final class ApplicationTest extends TestCase
{
    public function testTheContractsEndpointsAnswer(): void
    {
        $kernel = TestContainer::kernel();

        $health = $kernel->handle(Requests::get('/health'));
        $metrics = $kernel->handle(Requests::get('/metrics'));
        $tools = $kernel->handle(Requests::get('/mcp-tools/admin.graphql'));

        self::assertSame(['status' => 'ok', 'checks' => ['database' => 'ok']], Responses::json($health));
        self::assertStringContainsString("brain_outbox_pending 0\n", (string) $metrics->getBody());
        self::assertSame('application/graphql; charset=utf-8', $tools->getHeaderLine('content-type'));
        self::assertStringContainsString('@mcpTool(name: "brain_get_memory"', (string) $tools->getBody());
        self::assertNotSame('', $health->getHeaderLine('x-correlation-id'), 'the middleware ran');
    }

    public function testAMemoryMadeIsReadBack(): void
    {
        $kernel = TestContainer::kernel();

        $made = Responses::json($kernel->handle(Requests::json('/graphql/admin', [
            'query' => 'mutation { createBrainMemory(input: {kind: PLACE, title: "Balaton", origin: "been there",'
                . ' happenedShape: {type: "Point", coordinates: [17.9, 46.9]}}) { memory { id } actionId } }',
        ])));
        self::assertIsArray($made);
        self::assertIsArray($made['data'] ?? null);
        $payload = $made['data']['createBrainMemory'] ?? null;
        self::assertIsArray($payload);
        self::assertIsArray($payload['memory'] ?? null);
        $id = $payload['memory']['id'] ?? null;
        self::assertIsString($id);
        self::assertIsString($payload['actionId'] ?? null);

        $read = $kernel->handle(Requests::json('/graphql/admin', [
            'query' => 'query($id: ID!) { brainMemory(id: $id) { kind title origin happenedShape madeBy } }',
            'variables' => ['id' => $id],
        ]));

        self::assertSame(['data' => ['brainMemory' => [
            'kind' => 'PLACE',
            'title' => 'Balaton',
            'origin' => 'been there',
            'happenedShape' => ['type' => 'Point', 'coordinates' => [17.9, 46.9]],
            'madeBy' => 'OWNER',
        ]]], Responses::json($read));
    }

    public function testALinkMadeIsReadBackFromBothEnds(): void
    {
        $kernel = TestContainer::kernel();
        $bike = self::makeNote($kernel, 'The bike');
        $chain = self::makeNote($kernel, 'Chain replaced');

        $linked = Responses::json($kernel->handle(Requests::json('/graphql/admin', [
            'query' => 'mutation($from: ID!, $to: ID!) { linkBrainMemories(input: {fromId: $from, toId: $to,'
                . ' type: ABOUT}) { memory { id } actionId userErrors { code } } }',
            'variables' => ['from' => $chain, 'to' => $bike],
        ])));
        self::assertIsArray($linked);
        self::assertIsArray($linked['data'] ?? null);
        $payload = $linked['data']['linkBrainMemories'] ?? null;
        self::assertIsArray($payload);
        self::assertSame(['id' => $chain], $payload['memory'] ?? null);
        self::assertSame([], $payload['userErrors'] ?? null);

        $query = 'query($id: ID!) { brainMemory(id: $id) { links { type status outgoing other { id title } } } }';
        $fromChain = Responses::json($kernel->handle(Requests::json('/graphql/admin', [
            'query' => $query,
            'variables' => ['id' => $chain],
        ])));
        $fromBike = Responses::json($kernel->handle(Requests::json('/graphql/admin', [
            'query' => $query,
            'variables' => ['id' => $bike],
        ])));

        self::assertSame(['data' => ['brainMemory' => ['links' => [[
            'type' => 'ABOUT',
            'status' => 'CONFIRMED',
            'outgoing' => true,
            'other' => ['id' => $bike, 'title' => 'The bike'],
        ]]]]], $fromChain);
        self::assertSame(['data' => ['brainMemory' => ['links' => [[
            'type' => 'ABOUT',
            'status' => 'CONFIRMED',
            'outgoing' => false,
            'other' => ['id' => $chain, 'title' => 'Chain replaced'],
        ]]]]], $fromBike);
    }

    private static function makeNote(Kernel $kernel, string $title): string
    {
        $made = Responses::json($kernel->handle(Requests::json('/graphql/admin', [
            'query' => 'mutation($title: String!) { createBrainMemory(input: {kind: NOTE, title: $title,'
                . ' origin: "the owner said so"}) { memory { id } } }',
            'variables' => ['title' => $title],
        ])));
        self::assertIsArray($made);
        self::assertIsArray($made['data'] ?? null);
        $payload = $made['data']['createBrainMemory'] ?? null;
        self::assertIsArray($payload);
        self::assertIsArray($payload['memory'] ?? null);
        $id = $payload['memory']['id'] ?? null;
        self::assertIsString($id);

        return $id;
    }
}
