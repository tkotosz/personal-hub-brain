<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Kernel;

/**
 * End to end, through the booted kernel: a merge previewed, made, read back (the note moved, the
 * memory merged deleted and linked), refused when repeated, and unmerged. The rules are the
 * features', the answers the port tests'.
 */
final class MergeTest extends TestCase
{
    private const string MERGE = 'mutation($input: MergeBrainMemoriesInput!) { mergeBrainMemories(input: $input)'
        . ' { actionId memory { id title notes { text } } summary { movedNotes movedLinks dropped }'
        . ' userErrors { code message } } }';
    private const string UNMERGE = 'mutation($input: UnmergeBrainMemoriesInput!) { unmergeBrainMemories(input: $input)'
        . ' { actionId memory { id title deletedAt notes { text } links { type outgoing } } userErrors { code } } }';
    private const string READ = 'query($id: ID!) { brainMemory(id: $id) { title deletedAt notes { text }'
        . ' links { type outgoing other { id } } } }';

    public function testAMergeIsPreviewedMadeReadBackAndUnmerged(): void
    {
        $kernel = TestContainer::kernel();
        $kept = GraphQLCalls::makeNote($kernel, 'Water meter');
        $gone = GraphQLCalls::makeNote($kernel, 'Vízóra');
        GraphQLCalls::graphql($kernel, 'mutation($id: ID!) { addBrainNote(input: {memoryId: $id, text: "123.45 m3"})'
            . ' { actionId } }', ['id' => $gone]);

        $preview = GraphQLCalls::graphql($kernel, self::MERGE, ['input' => [
            'memoryId' => $gone,
            'intoId' => $kept,
            'preview' => true,
        ]]);

        self::assertNull(GraphQLCalls::dataAt($preview, 'mergeBrainMemories', 'actionId'));
        self::assertSame(1, GraphQLCalls::dataAt($preview, 'mergeBrainMemories', 'summary', 'movedNotes'));
        self::assertNull(GraphQLCalls::dataAt(self::read($kernel, $gone), 'brainMemory', 'deletedAt'));

        $merged = GraphQLCalls::graphql($kernel, self::MERGE, ['input' => ['memoryId' => $gone, 'intoId' => $kept]]);

        $merge = GraphQLCalls::dataAt($merged, 'mergeBrainMemories', 'actionId');
        self::assertIsString($merge);
        self::assertSame([], GraphQLCalls::dataAt($merged, 'mergeBrainMemories', 'userErrors'));
        self::assertSame($kept, GraphQLCalls::dataAt($merged, 'mergeBrainMemories', 'memory', 'id'));
        self::assertSame(
            '123.45 m3',
            GraphQLCalls::dataAt($merged, 'mergeBrainMemories', 'memory', 'notes', '0', 'text'),
        );
        self::assertSame(1, GraphQLCalls::dataAt($merged, 'mergeBrainMemories', 'summary', 'movedNotes'));
        $away = self::read($kernel, $gone);
        self::assertNotNull(GraphQLCalls::dataAt($away, 'brainMemory', 'deletedAt'));
        self::assertSame([], GraphQLCalls::dataAt($away, 'brainMemory', 'notes'));
        self::assertSame('MERGED_INTO', GraphQLCalls::dataAt($away, 'brainMemory', 'links', '0', 'type'));
        self::assertSame($kept, GraphQLCalls::dataAt($away, 'brainMemory', 'links', '0', 'other', 'id'));

        $again = GraphQLCalls::graphql($kernel, self::MERGE, ['input' => ['memoryId' => $gone, 'intoId' => $kept]]);
        self::assertSame(
            'MEMORY_DELETED',
            GraphQLCalls::dataAt($again, 'mergeBrainMemories', 'userErrors', '0', 'code'),
        );

        $unmerged = GraphQLCalls::graphql($kernel, self::UNMERGE, ['input' => ['actionId' => $merge]]);

        self::assertSame([], GraphQLCalls::dataAt($unmerged, 'unmergeBrainMemories', 'userErrors'));
        self::assertNotNull(GraphQLCalls::dataAt($unmerged, 'unmergeBrainMemories', 'actionId'));
        self::assertSame($gone, GraphQLCalls::dataAt($unmerged, 'unmergeBrainMemories', 'memory', 'id'));
        self::assertNull(GraphQLCalls::dataAt($unmerged, 'unmergeBrainMemories', 'memory', 'deletedAt'));
        self::assertSame(
            '123.45 m3',
            GraphQLCalls::dataAt($unmerged, 'unmergeBrainMemories', 'memory', 'notes', '0', 'text'),
        );
        self::assertSame([], GraphQLCalls::dataAt(self::read($kernel, $kept), 'brainMemory', 'notes'));

        $twice = GraphQLCalls::graphql($kernel, self::UNMERGE, ['input' => ['actionId' => $merge]]);
        self::assertSame(
            'ALREADY_TAKEN_BACK',
            GraphQLCalls::dataAt($twice, 'unmergeBrainMemories', 'userErrors', '0', 'code'),
        );
    }

    public function testTwoKindsAreRefused(): void
    {
        $kernel = TestContainer::kernel();
        $note = GraphQLCalls::makeNote($kernel, 'Water meter');
        $topic = GraphQLCalls::graphql($kernel, 'mutation { createBrainMemory(input: {kind: TOPIC, title: "Meters",'
            . ' origin: "the owner said so"}) { memory { id } } }');

        $refused = GraphQLCalls::graphql($kernel, self::MERGE, ['input' => [
            'memoryId' => GraphQLCalls::dataAt($topic, 'createBrainMemory', 'memory', 'id'),
            'intoId' => $note,
        ]]);

        self::assertSame(
            'DIFFERENT_KINDS',
            GraphQLCalls::dataAt($refused, 'mergeBrainMemories', 'userErrors', '0', 'code'),
        );
    }

    /** @return array<mixed> */
    private static function read(Kernel $kernel, string $id): array
    {
        return GraphQLCalls::graphql($kernel, self::READ, ['id' => $id]);
    }
}
