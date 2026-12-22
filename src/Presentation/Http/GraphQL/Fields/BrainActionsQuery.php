<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\RecentActions\Data\PageOfActions;
use App\Application\RecentActions\ReadModel\ActionPage;
use App\Application\RecentActions\RecentActions;
use App\Domain\Memory\InvalidValue;
use App\Presentation\Http\GraphQL\ActionShapes;
use App\Presentation\Http\GraphQL\Arguments;
use App\Presentation\Http\GraphQL\Caller;
use App\Presentation\Http\GraphQL\Client;
use App\Presentation\Http\GraphQL\UserErrors;
use GraphQL\Error\UserError;
use PersonalHub\Sdk\GraphQL\Connection;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** `Query.brainActions(first, after)`: RecentActions; the change log's actions, newest first, a page at a time. */
final readonly class BrainActionsQuery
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
        $page = $this->pipelines->run(RecentActions::class, new PageOfActions(
            $this->caller->maker($client),
            is_int($first) ? $first : null,
            // a cursor that is not one of ours names no action: the use case refuses it
            $cursor === null ? null : Connection::decodeCursor($cursor) ?? '',
        ));

        return match (true) {
            $page instanceof ActionPage => ActionShapes::connection($page),
            $page instanceof InvalidValue => throw new UserError(UserErrors::of($page)[0]['message']),
            $page instanceof BrokenPipe => throw new RuntimeException(
                'The actions could not be read',
                0,
                $page->exception,
            ),
        };
    }
}
