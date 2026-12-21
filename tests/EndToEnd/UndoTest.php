<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Kernel;

/**
 * End to end, through the booted kernel: a memory renamed, the action found in `brainActions`,
 * undone and read back with the old title, and the undo undone. The rules are the features', the
 * answers the port tests'.
 */
final class UndoTest extends TestCase
{
    private const string ACTIONS = 'query($first: Int, $after: String) { brainActions(first: $first, after: $after)'
        . ' { nodes { id reason undoes undoneBy changedRows } pageInfo { hasNextPage endCursor } totalCount } }';
    private const string UNDO = 'mutation($input: UndoBrainActionInput!) { undoBrainAction(input: $input)'
        . ' { actionId undone { id undoneBy } userErrors { code message } } }';

    public function testARenameIsUndoneAndTheUndoIsUndone(): void
    {
        $kernel = TestContainer::kernel();
        $id = GraphQLCalls::makeNote($kernel, 'Water meter');
        $renamed = GraphQLCalls::graphql($kernel, 'mutation($id: ID!) { changeBrainMemory(input: {memoryId: $id,'
            . ' title: "Gas meter"}) { actionId } }', ['id' => $id]);
        $rename = GraphQLCalls::dataAt($renamed, 'changeBrainMemory', 'actionId');
        self::assertIsString($rename);

        $listed = GraphQLCalls::graphql($kernel, self::ACTIONS, ['first' => 1]);

        self::assertSame($rename, GraphQLCalls::dataAt($listed, 'brainActions', 'nodes', '0', 'id'));
        self::assertSame(
            'change note "Water meter": title',
            GraphQLCalls::dataAt($listed, 'brainActions', 'nodes', '0', 'reason'),
        );
        self::assertSame(1, GraphQLCalls::dataAt($listed, 'brainActions', 'nodes', '0', 'changedRows'));
        self::assertSame(2, GraphQLCalls::dataAt($listed, 'brainActions', 'totalCount'));
        self::assertTrue(GraphQLCalls::dataAt($listed, 'brainActions', 'pageInfo', 'hasNextPage'));

        $undone = GraphQLCalls::graphql($kernel, self::UNDO, ['input' => ['actionId' => $rename]]);

        $undo = GraphQLCalls::dataAt($undone, 'undoBrainAction', 'actionId');
        self::assertIsString($undo);
        self::assertSame($rename, GraphQLCalls::dataAt($undone, 'undoBrainAction', 'undone', 'id'));
        self::assertSame($undo, GraphQLCalls::dataAt($undone, 'undoBrainAction', 'undone', 'undoneBy'));
        self::assertSame([], GraphQLCalls::dataAt($undone, 'undoBrainAction', 'userErrors'));
        self::assertSame('Water meter', self::title($kernel, $id));

        $again = GraphQLCalls::graphql($kernel, self::UNDO, ['input' => ['actionId' => $rename]]);
        self::assertSame('ALREADY_UNDONE', GraphQLCalls::dataAt($again, 'undoBrainAction', 'userErrors', '0', 'code'));

        GraphQLCalls::graphql($kernel, self::UNDO, ['input' => ['actionId' => $undo]]);

        self::assertSame('Gas meter', self::title($kernel, $id));
    }

    public function testThePagesGoOnAfterTheCursor(): void
    {
        $kernel = TestContainer::kernel();
        GraphQLCalls::makeNote($kernel, 'One');
        GraphQLCalls::makeNote($kernel, 'Two');
        GraphQLCalls::makeNote($kernel, 'Three');

        $first = GraphQLCalls::graphql($kernel, self::ACTIONS, ['first' => 2]);
        $cursor = GraphQLCalls::dataAt($first, 'brainActions', 'pageInfo', 'endCursor');
        self::assertIsString($cursor);
        $second = GraphQLCalls::graphql($kernel, self::ACTIONS, ['first' => 2, 'after' => $cursor]);

        self::assertSame(
            ['create note "Three"', 'create note "Two"'],
            [
                GraphQLCalls::dataAt($first, 'brainActions', 'nodes', '0', 'reason'),
                GraphQLCalls::dataAt($first, 'brainActions', 'nodes', '1', 'reason'),
            ],
        );
        self::assertSame(
            'create note "One"',
            GraphQLCalls::dataAt($second, 'brainActions', 'nodes', '0', 'reason'),
        );
        self::assertNull(GraphQLCalls::dataAt($second, 'brainActions', 'nodes', '1'));
        self::assertFalse(GraphQLCalls::dataAt($second, 'brainActions', 'pageInfo', 'hasNextPage'));
    }

    private static function title(Kernel $kernel, string $id): mixed
    {
        return GraphQLCalls::dataAt(
            GraphQLCalls::graphql($kernel, 'query($id: ID!) { brainMemory(id: $id) { title } }', ['id' => $id]),
            'brainMemory',
            'title',
        );
    }
}
