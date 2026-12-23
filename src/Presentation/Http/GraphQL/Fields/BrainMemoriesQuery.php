<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\ListMemories\Data\MemoriesToList;
use App\Application\ListMemories\ListMemories;
use App\Application\ListMemories\ReadModel\MemoryPage;
use App\Domain\Memory\InvalidValue;
use App\Presentation\Http\GraphQL\Arguments;
use App\Presentation\Http\GraphQL\Caller;
use App\Presentation\Http\GraphQL\Client;
use App\Presentation\Http\GraphQL\Shapes;
use App\Presentation\Http\GraphQL\UserErrors;
use GraphQL\Error\UserError;
use PersonalHub\Sdk\GraphQL\Connection;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** `Query.brainMemories`: ListMemories; a mind's memories, the latest or the highest score first, a page at a time. */
final readonly class BrainMemoriesQuery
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
        $cursor = Arguments::string($args, 'after');
        $page = $this->pipelines->run(ListMemories::class, new MemoriesToList(
            $this->caller->maker($client),
            Arguments::enum($args, 'mind') ?? 'owner',
            Arguments::enum($args, 'kind'),
            Arguments::string($args, 'happenedFrom'),
            Arguments::string($args, 'happenedTo'),
            Arguments::enum($args, 'order') ?? 'latest',
            is_int($first) ? $first : null,
            // a cursor that is not one of ours names no memory: the use case refuses it
            $cursor === null ? null : Connection::decodeCursor($cursor) ?? '',
        ));

        return match (true) {
            $page instanceof MemoryPage => self::connection($page),
            $page instanceof InvalidValue => throw new UserError(UserErrors::of($page)[0]['message']),
            $page instanceof BrokenPipe => throw new RuntimeException(
                'The memories could not be read',
                0,
                $page->exception,
            ),
        };
    }

    /** @return array<string, mixed> a BrainMemoryConnection; the cursor holds the page's last memory's id */
    private static function connection(MemoryPage $page): array
    {
        $last = $page->memories === [] ? null : $page->memories[array_key_last($page->memories)];

        return [
            'nodes' => array_map(Shapes::listed(...), $page->memories),
            'pageInfo' => [
                'hasNextPage' => $page->hasNextPage,
                'endCursor' => $last === null ? null : Connection::encodeCursor($last->memory->ref->id->asString()),
            ],
            'totalCount' => $page->total,
        ];
    }
}
