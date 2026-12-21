<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

/**
 * A GraphQL request, as the gateways send it: the query, its variables, the operation's name and the
 * client it comes from (`ReadGraphQLRequest`).
 */
final readonly class GraphQLRequest
{
    /** @param array<string, mixed>|null $variables */
    public function __construct(
        public string $query,
        public ?array $variables = null,
        public ?string $operationName = null,
        public ?Client $client = null,
    ) {
    }
}
