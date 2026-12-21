<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;

/**
 * End to end, through the booted kernel: memories made, then found by a word without accents, by an
 * alias and by a note, and a refusal. The rules are the features', the answers the port tests'.
 */
final class SearchTest extends TestCase
{
    private const string SEARCH = 'query($words: String!, $mind: BrainSearchMind, $first: Int) {'
        . ' brainSearch(words: $words, mind: $mind, first: $first) { hits { memory { id title } matchedIn } total } }';

    public function testMemoriesAreFoundByAWordWithoutAccentsByAnAliasAndByANote(): void
    {
        $kernel = TestContainer::kernel();
        $meter = GraphQLCalls::makeNote($kernel, 'Vízóra leolvasás');
        $ride = GraphQLCalls::makeNote($kernel, 'Afternoon ride');
        $weekend = GraphQLCalls::makeNote($kernel, 'Weekend');
        GraphQLCalls::graphql($kernel, 'mutation($id: ID!) { addBrainAlias(input: {memoryId: $id,'
            . ' alias: "the Balaton loop"}) { actionId } }', ['id' => $ride]);
        GraphQLCalls::graphql($kernel, 'mutation($id: ID!) { addBrainNote(input: {memoryId: $id,'
            . ' text: "rode the Balaton loop again"}) { actionId } }', ['id' => $weekend]);

        $byWord = GraphQLCalls::graphql($kernel, self::SEARCH, ['words' => 'vizora']);
        $byAlias = GraphQLCalls::graphql($kernel, self::SEARCH, ['words' => 'balaton loop']);
        $byNote = GraphQLCalls::graphql($kernel, self::SEARCH, ['words' => 'rode again']);

        self::assertSame($meter, GraphQLCalls::dataAt($byWord, 'brainSearch', 'hits', '0', 'memory', 'id'));
        self::assertSame(['title'], GraphQLCalls::dataAt($byWord, 'brainSearch', 'hits', '0', 'matchedIn'));
        self::assertSame(1, GraphQLCalls::dataAt($byWord, 'brainSearch', 'total'));
        self::assertSame(2, GraphQLCalls::dataAt($byAlias, 'brainSearch', 'total'));
        self::assertSame($ride, GraphQLCalls::dataAt($byAlias, 'brainSearch', 'hits', '0', 'memory', 'id'));
        self::assertSame(
            ['alias "the Balaton loop"'],
            GraphQLCalls::dataAt($byAlias, 'brainSearch', 'hits', '0', 'matchedIn'),
        );
        self::assertSame($weekend, GraphQLCalls::dataAt($byAlias, 'brainSearch', 'hits', '1', 'memory', 'id'));
        self::assertSame(['a note'], GraphQLCalls::dataAt($byAlias, 'brainSearch', 'hits', '1', 'matchedIn'));
        self::assertSame($weekend, GraphQLCalls::dataAt($byNote, 'brainSearch', 'hits', '0', 'memory', 'id'));
        self::assertSame(1, GraphQLCalls::dataAt($byNote, 'brainSearch', 'total'));
    }

    public function testClaudesMindIsSearchedOnlyWhenAskedForAndMostIsRefusedOutOfRange(): void
    {
        $kernel = TestContainer::kernel();
        GraphQLCalls::makeNote($kernel, 'Vízóra');
        GraphQLCalls::graphql($kernel, 'mutation { createBrainMemory(input: {mind: CLAUDE, kind: NOTE,'
            . ' title: "Vízóra tip", origin: "Claude learned it"}) { actionId } }');

        $owners = GraphQLCalls::graphql($kernel, self::SEARCH, ['words' => 'vízóra']);
        $claudes = GraphQLCalls::graphql($kernel, self::SEARCH, ['words' => 'vízóra', 'mind' => 'CLAUDE']);
        $both = GraphQLCalls::graphql($kernel, self::SEARCH, ['words' => 'vízóra', 'mind' => 'BOTH', 'first' => 1]);
        $refused = GraphQLCalls::graphql($kernel, self::SEARCH, ['words' => 'vízóra', 'first' => 51]);

        self::assertSame(1, GraphQLCalls::dataAt($owners, 'brainSearch', 'total'));
        self::assertSame('Vízóra tip', GraphQLCalls::dataAt($claudes, 'brainSearch', 'hits', '0', 'memory', 'title'));
        self::assertSame(2, GraphQLCalls::dataAt($both, 'brainSearch', 'total'));
        $hits = GraphQLCalls::at($both, ['data', 'brainSearch', 'hits']);
        self::assertIsArray($hits);
        self::assertCount(1, $hits);
        self::assertSame('most is not 1 to 50', GraphQLCalls::at($refused, ['errors', '0', 'message']));
    }
}
