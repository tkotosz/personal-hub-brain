<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Kernel;

/** End to end: references added, marked, removed and a file attached, each read back through brainMemory. */
final class ReferencesTest extends TestCase
{
    private const string FILE = '0194a000-0000-7000-8000-000000000031';

    public function testAReferenceIsAddedMarkedAndRemoved(): void
    {
        $kernel = TestContainer::kernel();
        $memory = GraphQLCalls::makeNote($kernel, 'Afternoon Ride');

        $added = GraphQLCalls::graphql(
            $kernel,
            'mutation($id: ID!) { addBrainReference(input: {memoryId: $id, address: "hub://activities/123",'
            . ' smallCopy: {title: "Afternoon Ride"}}) { actionId userErrors { code } } }',
            ['id' => $memory],
        );
        self::assertIsString(GraphQLCalls::dataAt($added, 'addBrainReference', 'actionId'));
        $references = $this->references($kernel, $memory);
        self::assertCount(1, $references);
        self::assertSame('hub://activities/123', $references[0]['address']);
        self::assertSame(['title' => 'Afternoon Ride'], $references[0]['smallCopy']);
        self::assertNull($references[0]['goneAt']);
        $id = $references[0]['id'];

        $marked = GraphQLCalls::graphql(
            $kernel,
            'mutation($id: ID!) { markBrainReference(input: {referenceId: $id, mark: GONE,'
            . ' since: "2026-12-01T10:00:00Z"}) { actionId } }',
            ['id' => $id],
        );
        self::assertIsString(GraphQLCalls::dataAt($marked, 'markBrainReference', 'actionId'));
        $references = $this->references($kernel, $memory);
        self::assertStringStartsWith('2026-12-01T10:00:00', self::asString($references[0]['goneAt']));
        self::assertNull($references[0]['brokenAt']);

        $removed = GraphQLCalls::graphql(
            $kernel,
            'mutation($id: ID!) { removeBrainReference(input: {referenceId: $id}) { actionId } }',
            ['id' => $id],
        );
        self::assertIsString(GraphQLCalls::dataAt($removed, 'removeBrainReference', 'actionId'));
        self::assertSame([], $this->references($kernel, $memory));
    }

    public function testAnAddressOfAnotherMemoryIsRefused(): void
    {
        $kernel = TestContainer::kernel();
        $first = GraphQLCalls::makeNote($kernel, 'Afternoon Ride');
        $second = GraphQLCalls::makeNote($kernel, 'Morning Ride');
        $add = 'mutation($id: ID!) { addBrainReference(input: {memoryId: $id, address: "https://example.com/ride"})'
            . ' { actionId userErrors { code } } }';
        GraphQLCalls::graphql($kernel, $add, ['id' => $first]);

        $again = GraphQLCalls::graphql($kernel, $add, ['id' => $second]);

        self::assertSame(
            [['code' => 'REFERENCE_TAKEN']],
            GraphQLCalls::dataAt($again, 'addBrainReference', 'userErrors'),
        );
        self::assertSame([], $this->references($kernel, $second));
    }

    public function testAFileIsAttachedAndReadBackAsAReference(): void
    {
        $kernel = TestContainer::kernel();
        $memory = GraphQLCalls::makeNote($kernel, 'Afternoon Ride');

        $attached = GraphQLCalls::graphql(
            $kernel,
            'mutation($id: ID!, $file: ID!) { attachBrainFile(input: {memoryId: $id, fileId: $file,'
            . ' path: "brain/note/m1/policy.pdf", name: "policy.pdf", mediaType: "application/pdf", size: 48213})'
            . ' { actionId userErrors { code } } }',
            ['id' => $memory, 'file' => self::FILE],
        );

        self::assertSame([], GraphQLCalls::dataAt($attached, 'attachBrainFile', 'userErrors'));
        $references = $this->references($kernel, $memory);
        self::assertCount(1, $references);
        self::assertSame('hub://files/' . self::FILE, $references[0]['address']);
        self::assertEquals(
            [
                'path' => 'brain/note/m1/policy.pdf',
                'name' => 'policy.pdf',
                'mediaType' => 'application/pdf',
                'size' => 48213,
            ],
            $references[0]['smallCopy'],
        );
    }

    /** @return list<array<string, mixed>> */
    private function references(Kernel $kernel, string $memory): array
    {
        $read = GraphQLCalls::graphql(
            $kernel,
            'query($id: ID!) { brainMemory(id: $id) { references { id address smallCopy goneAt brokenAt } } }',
            ['id' => $memory],
        );
        $references = GraphQLCalls::dataAt($read, 'brainMemory', 'references');
        self::assertIsArray($references);
        $list = [];
        foreach ($references as $reference) {
            self::assertIsArray($reference);
            $row = [];
            foreach ($reference as $field => $value) {
                $row[(string) $field] = $value;
            }
            $list[] = $row;
        }

        return $list;
    }

    private static function asString(mixed $value): string
    {
        self::assertIsString($value);

        return $value;
    }
}
