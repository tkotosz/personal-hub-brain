<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\Mind;
use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Tests\Support\TestRows;
use App\Tests\TestContainer;
use LogicException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Tkotosz\Container\Container;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\StandIn;

/**
 * What the GraphQL endpoint's port tests share: a request made, sent to the endpoint with
 * stand-ins in place of its use cases, and memories and ids to give the stand-ins. Each field's
 * port tests are a test class of their own in this folder (`<Field>Test`).
 */
final class GraphQLPort
{
    /** @param array<string, mixed> $with */
    public static function memory(string $ref, array $with = []): Memory
    {
        $memory = Memory::fromRow(TestRows::memory(TestRows::id(self::id($ref)), Mind::Owner, $with));

        return $memory instanceof Memory ? $memory : throw new LogicException("{$memory->field} {$memory->problem}");
    }

    public static function ref(string $ref): MemoryRef
    {
        $made = MemoryRef::from($ref);

        return $made instanceof MemoryRef ? $made : throw new LogicException("{$ref} is no memory");
    }

    public static function id(string $ref): string
    {
        return substr($ref, strlen('owner/'));
    }

    /**
     * @param array<string, mixed> $variables
     * @param array<string, string> $headers
     */
    public static function query(string $query, array $variables = [], array $headers = []): ServerRequestInterface
    {
        $request = Requests::json('/graphql/admin', ['query' => $query, 'variables' => $variables]);
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        return $request;
    }

    /** @param array<class-string, StandIn> $standIns */
    public static function send(ServerRequestInterface $request, array $standIns): ResponseInterface
    {
        // the resolvers run the use cases through the container's Pipelines: the stand-ins go there
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with($standIns),
        ]);
        $endpoint = $container->get(Pipelines::class)->resolve(AdminGraphQLEndpoint::class);
        $answer = $endpoint($request);
        if (!$answer instanceof ResponseInterface) {
            throw new LogicException('The endpoint did not answer the request');
        }

        return $answer;
    }
}
