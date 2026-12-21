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

    public function testAnAliasAddedIsReadBackAndRemoved(): void
    {
        $kernel = TestContainer::kernel();
        $made = Responses::json($kernel->handle(Requests::json('/graphql/admin', [
            'query' => 'mutation { createBrainMemory(input: {kind: NOTE, title: "Afternoon Ride", origin: "rode it"})'
                . ' { memory { id } } }',
        ])));
        self::assertIsArray($made);
        $id = self::at($made, ['data', 'createBrainMemory', 'memory', 'id']);

        $added = Responses::json($kernel->handle(Requests::json('/graphql/admin', [
            'query' => 'mutation($id: ID!) { addBrainAlias(input: {memoryId: $id, alias: "the Balaton loop"})'
                . ' { memory { aliases { id name } } userErrors { code } } }',
            'variables' => ['id' => $id],
        ])));
        self::assertIsArray($added);
        $aliases = self::at($added, ['data', 'addBrainAlias', 'memory', 'aliases']);
        self::assertIsArray($aliases);
        self::assertCount(1, $aliases);
        self::assertIsArray($aliases[0]);
        self::assertSame('the Balaton loop', $aliases[0]['name'] ?? null);

        $removed = Responses::json($kernel->handle(Requests::json('/graphql/admin', [
            'query' => 'mutation($id: ID!) { removeBrainAlias(input: {aliasId: $id}) { memory { aliases { id } } } }',
            'variables' => ['id' => $aliases[0]['id'] ?? null],
        ])));
        self::assertIsArray($removed);
        self::assertSame([], self::at($removed, ['data', 'removeBrainAlias', 'memory', 'aliases']));
    }

    public function testANoteAddedIsReadBack(): void
    {
        $kernel = TestContainer::kernel();
        $made = Responses::json($kernel->handle(Requests::json('/graphql/admin', [
            'query' => 'mutation { createBrainMemory(input: {kind: NOTE, title: "Water meter", origin: "read it"})'
                . ' { memory { id } } }',
        ])));
        self::assertIsArray($made);
        self::assertIsArray($made['data'] ?? null);
        self::assertIsArray($made['data']['createBrainMemory'] ?? null);
        self::assertIsArray($made['data']['createBrainMemory']['memory'] ?? null);
        $id = $made['data']['createBrainMemory']['memory']['id'] ?? null;
        self::assertIsString($id);

        $added = Responses::json($kernel->handle(Requests::json('/graphql/admin', [
            'query' => 'mutation($id: ID!) { addBrainNote(input: {memoryId: $id, text: "123.45 m3"})'
                . ' { memory { notes { text madeBy } } actionId userErrors { code } } }',
            'variables' => ['id' => $id],
        ])));
        self::assertIsArray($added);
        self::assertIsArray($added['data'] ?? null);
        self::assertIsArray($added['data']['addBrainNote'] ?? null);
        self::assertIsString($added['data']['addBrainNote']['actionId'] ?? null);

        $read = $kernel->handle(Requests::json('/graphql/admin', [
            'query' => 'query($id: ID!) { brainMemory(id: $id) { notes { text madeBy } } }',
            'variables' => ['id' => $id],
        ]));

        self::assertSame(
            ['data' => ['brainMemory' => ['notes' => [['text' => '123.45 m3', 'madeBy' => 'OWNER']]]]],
            Responses::json($read),
        );
        $memory = $added['data']['addBrainNote']['memory'] ?? null;
        self::assertIsArray($memory);
        self::assertSame([['text' => '123.45 m3', 'madeBy' => 'OWNER']], $memory['notes'] ?? null);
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

    public function testAMemoryChangedDeletedAndRestoredIsReadBackEachTime(): void
    {
        $kernel = TestContainer::kernel();
        $made = self::graphql($kernel, 'mutation { createBrainMemory(input: {kind: TOPIC, title: "The bike",'
            . ' origin: "owned it", why: "it matters"}) { memory { id } } }');
        $id = self::dataAt($made, 'createBrainMemory', 'memory', 'id');
        self::assertIsString($id);
        $read = 'query($id: ID!) { brainMemory(id: $id) { title why deletedAt } }';

        $changed = self::graphql(
            $kernel,
            'mutation($input: ChangeBrainMemoryInput!) { changeBrainMemory(input: $input) { actionId } }',
            ['input' => ['memoryId' => $id, 'title' => 'The road bike', 'why' => null]],
        );
        self::assertIsString(self::dataAt($changed, 'changeBrainMemory', 'actionId'));
        self::assertSame(
            ['title' => 'The road bike', 'why' => null, 'deletedAt' => null],
            self::dataAt(self::graphql($kernel, $read, ['id' => $id]), 'brainMemory'),
        );

        self::graphql(
            $kernel,
            'mutation($input: DeleteBrainMemoryInput!) { deleteBrainMemory(input: $input) { actionId } }',
            ['input' => ['memoryId' => $id]],
        );
        self::assertIsString(self::dataAt(self::graphql($kernel, $read, ['id' => $id]), 'brainMemory', 'deletedAt'));

        self::graphql(
            $kernel,
            'mutation($input: RestoreBrainMemoryInput!) { restoreBrainMemory(input: $input) { actionId } }',
            ['input' => ['memoryId' => $id]],
        );
        self::assertSame(
            ['title' => 'The road bike', 'why' => null, 'deletedAt' => null],
            self::dataAt(self::graphql($kernel, $read, ['id' => $id]), 'brainMemory'),
        );
    }

    /**
     * @param array<mixed> $json
     * @param list<string> $path
     */
    private static function at(array $json, array $path): mixed
    {
        foreach ($path as $key) {
            self::assertIsArray($json);
            self::assertArrayHasKey($key, $json);
            $json = $json[$key];
        }

        return $json;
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

    /**
     * @param array<string, mixed> $variables
     * @return array<mixed>
     */
    private static function graphql(Kernel $kernel, string $query, array $variables = []): array
    {
        $json = Responses::json($kernel->handle(Requests::json(
            '/graphql/admin',
            ['query' => $query, 'variables' => $variables],
        )));
        self::assertIsArray($json);

        return $json;
    }

    /** What is at this path under the answer's `data`. */
    private static function dataAt(mixed $answer, string ...$path): mixed
    {
        $value = is_array($answer) ? $answer['data'] ?? null : null;
        foreach ($path as $key) {
            $value = is_array($value) ? $value[$key] ?? null : null;
        }

        return $value;
    }
}
