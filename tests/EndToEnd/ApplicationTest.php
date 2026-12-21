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

    public function testAMemoryChangedDeletedAndRestoredIsReadBackEachTime(): void
    {
        $kernel = TestContainer::kernel();
        $made = self::graphql($kernel, 'mutation { createBrainMemory(input: {kind: TOPIC, title: "The bike",'
            . ' origin: "owned it", why: "it matters"}) { memory { id } } }');
        $id = self::at($made, 'createBrainMemory', 'memory', 'id');
        self::assertIsString($id);
        $read = 'query($id: ID!) { brainMemory(id: $id) { title why deletedAt } }';

        $changed = self::graphql(
            $kernel,
            'mutation($input: ChangeBrainMemoryInput!) { changeBrainMemory(input: $input) { actionId } }',
            ['input' => ['id' => $id, 'title' => 'The road bike', 'why' => null]],
        );
        self::assertIsString(self::at($changed, 'changeBrainMemory', 'actionId'));
        self::assertSame(
            ['title' => 'The road bike', 'why' => null, 'deletedAt' => null],
            self::at(self::graphql($kernel, $read, ['id' => $id]), 'brainMemory'),
        );

        self::graphql(
            $kernel,
            'mutation($input: DeleteBrainMemoryInput!) { deleteBrainMemory(input: $input) { actionId } }',
            ['input' => ['id' => $id]],
        );
        self::assertIsString(self::at(self::graphql($kernel, $read, ['id' => $id]), 'brainMemory', 'deletedAt'));

        self::graphql(
            $kernel,
            'mutation($input: RestoreBrainMemoryInput!) { restoreBrainMemory(input: $input) { actionId } }',
            ['input' => ['id' => $id]],
        );
        self::assertSame(
            ['title' => 'The road bike', 'why' => null, 'deletedAt' => null],
            self::at(self::graphql($kernel, $read, ['id' => $id]), 'brainMemory'),
        );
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
    private static function at(mixed $answer, string ...$path): mixed
    {
        $value = is_array($answer) ? $answer['data'] ?? null : null;
        foreach ($path as $key) {
            $value = is_array($value) ? $value[$key] ?? null : null;
        }

        return $value;
    }
}
