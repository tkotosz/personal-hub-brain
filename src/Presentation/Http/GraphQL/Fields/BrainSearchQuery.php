<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\SearchMemories\Data\SearchCard;
use App\Application\SearchMemories\Data\SearchQuery;
use App\Application\SearchMemories\Data\SearchResults;
use App\Application\SearchMemories\SearchMemories;
use App\Domain\Memory\InvalidValue;
use App\Presentation\Http\GraphQL\Arguments;
use App\Presentation\Http\GraphQL\Caller;
use App\Presentation\Http\GraphQL\Client;
use App\Presentation\Http\GraphQL\Shapes;
use App\Presentation\Http\GraphQL\UserErrors;
use GraphQL\Error\UserError;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/**
 * `Query.brainSearch(words, mind, kind, happenedFrom, happenedTo, deleted, first)`: SearchMemories;
 * the owner's mind unless asked otherwise, deleted memories only when asked. A refusal is a
 * GraphQL error with the use case's message.
 */
final readonly class BrainSearchQuery
{
    public function __construct(private Pipelines $pipelines, private Caller $caller)
    {
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function __invoke(array $args, Client $client): array
    {
        $first = $args['first'] ?? null;
        $results = $this->pipelines->run(SearchMemories::class, new SearchQuery(
            $this->caller->maker($client),
            Arguments::string($args, 'words') ?? '',
            Arguments::enum($args, 'kind'),
            Arguments::enum($args, 'mind') ?? 'owner',
            Arguments::string($args, 'happenedFrom'),
            Arguments::string($args, 'happenedTo'),
            ($args['deleted'] ?? false) === true,
            is_int($first) ? $first : null,
        ));

        return match (true) {
            $results instanceof SearchResults => [
                'hits' => array_map(self::hit(...), $results->cards),
                'total' => $results->total,
                'meaningSkipped' => $results->meaningSkipped,
            ],
            $results instanceof InvalidValue => throw new UserError(UserErrors::of($results)[0]['message']),
            $results instanceof BrokenPipe => throw new RuntimeException(
                'The memories could not be searched',
                0,
                $results->exception,
            ),
        };
    }

    /** @return array<string, mixed> */
    private static function hit(SearchCard $card): array
    {
        return [
            'memory' => [
                'id' => $card->memory->asString(),
                'kind' => strtoupper($card->kind->value),
                'title' => $card->title,
                'happenedFrom' => $card->happenedFrom === null ? null : Shapes::time($card->happenedFrom),
                'deleted' => $card->deleted,
            ],
            'matchedIn' => $card->matchedIn,
        ];
    }
}
