<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\SearchMemories\Data\SearchCard;
use App\Application\SearchMemories\Data\SearchQuery;
use App\Application\SearchMemories\Data\SearchResults;
use App\Application\SearchMemories\ReadModel\SearchBranch;
use App\Application\SearchMemories\SearchMemories;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryRef;
use App\Tests\Support\TestRows;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Safe\DateTimeImmutable;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** Port tests of `brainSearch`: the arguments as the command, the results as the schema's shapes, each refusal. */
final class BrainSearchQueryTest extends TestCase
{
    private const string ID = '00000000-0000-7000-8000-000000000001';
    private const string QUERY = 'query($words: String!, $mind: BrainSearchMind, $kind: BrainKind, $from: DateTime,'
        . ' $to: DateTime, $deleted: Boolean, $first: Int) { brainSearch(words: $words, mind: $mind, kind: $kind,'
        . ' happenedFrom: $from, happenedTo: $to, deleted: $deleted, first: $first)'
        . ' { hits { memory { id kind title happenedFrom deleted } matchedIn } total meaningSkipped } }';

    public function testTheArgumentsAreTheQueryAsked(): void
    {
        $search = StandIn::giving(new SearchResults([], 0, false));

        GraphQLPort::send(GraphQLPort::query(self::QUERY, [
            'words' => 'vízóra',
            'mind' => 'BOTH',
            'kind' => 'TOPIC',
            'from' => '2026-03-01T00:00:00.000Z',
            'to' => '2026-04-01T00:00:00.000Z',
            'deleted' => true,
            'first' => 5,
        ]), [SearchMemories::class => $search]);

        self::assertEquals(
            new SearchQuery(
                Maker::Owner,
                'vízóra',
                'topic',
                'both',
                '2026-03-01T00:00:00.000Z',
                '2026-04-01T00:00:00.000Z',
                true,
                5,
            ),
            $search->received(),
        );
    }

    public function testWhatIsLeftOutIsTheOwnersMindNotDeletedAndTheUsualNumber(): void
    {
        $search = StandIn::giving(new SearchResults([], 0, false));

        GraphQLPort::send(GraphQLPort::query(self::QUERY, ['words' => 'vízóra']), [SearchMemories::class => $search]);

        self::assertEquals(
            new SearchQuery(Maker::Owner, 'vízóra', null, 'owner', null, null, false, null),
            $search->received(),
        );
    }

    public function testTheResultsAreHitsWithTheirMemoriesAndTheTotal(): void
    {
        $results = new SearchResults([
            self::card('Vízóra leolvasás', Kind::Topic, ['title'], '2026-03-01T10:00:00Z', false),
            self::card('Kerékpár', Kind::Note, ['alias "bike"', 'a note'], null, true),
        ], 7, true);

        $answer = GraphQLPort::send(
            GraphQLPort::query(self::QUERY, ['words' => 'x']),
            [SearchMemories::class => StandIn::giving($results)],
        );

        self::assertSame(['data' => ['brainSearch' => [
            'hits' => [
                [
                    'memory' => [
                        'id' => 'owner/' . self::ID,
                        'kind' => 'TOPIC',
                        'title' => 'Vízóra leolvasás',
                        'happenedFrom' => '2026-03-01T10:00:00.000Z',
                        'deleted' => false,
                    ],
                    'matchedIn' => ['title'],
                ],
                [
                    'memory' => [
                        'id' => 'owner/' . self::ID,
                        'kind' => 'NOTE',
                        'title' => 'Kerékpár',
                        'happenedFrom' => null,
                        'deleted' => true,
                    ],
                    'matchedIn' => ['alias "bike"', 'a note'],
                ],
            ],
            'total' => 7,
            'meaningSkipped' => true,
        ]]], Responses::json($answer));
    }

    public function testARefusalIsAGraphQlErrorWithTheUseCasesMessage(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::QUERY, ['words' => '!', 'first' => 51]),
            [SearchMemories::class => StandIn::giving(new InvalidValue('words', 'are empty: say what to look for'))],
        );

        self::assertSame('words are empty: say what to look for', self::firstError($answer));
    }

    public function testAStoreThatIsDownIsAGraphQlError(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::QUERY, ['words' => 'x']),
            [SearchMemories::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'Search'))],
        );

        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
        self::assertNull($json['data'] ?? null);
    }

    private static function firstError(ResponseInterface $answer): mixed
    {
        $json = Responses::json($answer);
        $errors = is_array($json) ? $json['errors'] ?? null : null;
        $first = is_array($errors) ? $errors[0] ?? null : null;

        return is_array($first) ? $first['message'] ?? null : null;
    }

    /** @param list<string> $matchedIn */
    private static function card(
        string $title,
        Kind $kind,
        array $matchedIn,
        ?string $happened,
        bool $deleted,
    ): SearchCard {
        $moment = $happened === null ? null : new DateTimeImmutable($happened);

        return new SearchCard(
            GraphQLPort::ref('owner/' . self::ID),
            $kind,
            $title,
            $moment,
            $moment,
            $deleted,
            $matchedIn,
            [SearchBranch::Spelling],
        );
    }
}
