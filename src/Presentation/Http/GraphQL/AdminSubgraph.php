<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Presentation\Http\GraphQL\Fields\BrainMemoryQuery;
use App\Presentation\Http\GraphQL\Fields\ChangeBrainMemoryMutation;
use App\Presentation\Http\GraphQL\Fields\CreateBrainMemoryMutation;
use App\Presentation\Http\GraphQL\Fields\DeleteBrainMemoryMutation;
use App\Presentation\Http\GraphQL\Fields\RestoreBrainMemoryMutation;
use Tkotosz\GraphQLFederation\Subgraph;

use function Safe\file_get_contents;

/**
 * The admin GraphQL subgraph (`schema/admin.graphql`, a Federation v2 subgraph): each field that
 * needs one resolved by its own class in `Fields/`, which runs a use case. Expected problems come
 * back as `userErrors`; a store that is down (a `BrokenPipe`) is a GraphQL error, as the
 * conventions say. A field's class is listed here by hand, in the schema's order.
 */
final class AdminSubgraph
{
    private ?Subgraph $subgraph = null;

    public function __construct(
        private readonly BrainMemoryQuery $brainMemory,
        private readonly CreateBrainMemoryMutation $createBrainMemory,
        private readonly ChangeBrainMemoryMutation $changeBrainMemory,
        private readonly DeleteBrainMemoryMutation $deleteBrainMemory,
        private readonly RestoreBrainMemoryMutation $restoreBrainMemory,
    ) {
    }

    public function subgraph(): Subgraph
    {
        return $this->subgraph ??= new Subgraph(
            sdl: file_get_contents(dirname(__DIR__, 4) . '/schema/admin.graphql'),
            resolvers: [
                'Query.brainMemory' => fn (mixed $root, array $args): ?array => ($this->brainMemory)($args),
                'Mutation.createBrainMemory' => fn (mixed $root, array $args): array
                    => ($this->createBrainMemory)($args),
                'Mutation.changeBrainMemory' => fn (mixed $root, array $args): array
                    => ($this->changeBrainMemory)($args),
                'Mutation.deleteBrainMemory' => fn (mixed $root, array $args): array
                    => ($this->deleteBrainMemory)($args),
                'Mutation.restoreBrainMemory' => fn (mixed $root, array $args): array
                    => ($this->restoreBrainMemory)($args),
            ],
        );
    }
}
