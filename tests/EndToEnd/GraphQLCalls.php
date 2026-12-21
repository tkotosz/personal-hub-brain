<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use PHPUnit\Framework\Assert;
use Turnout\Kernel;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

/**
 * What the end-to-end tests share: a GraphQL request sent to the booted kernel, what its answer
 * holds, and a note made to start from. Each part of the API has its end-to-end tests in a class
 * of its own in this folder.
 */
final class GraphQLCalls
{
    /**
     * @param array<mixed> $json
     * @param list<string> $path
     */
    public static function at(array $json, array $path): mixed
    {
        foreach ($path as $key) {
            Assert::assertIsArray($json);
            Assert::assertArrayHasKey($key, $json);
            $json = $json[$key];
        }

        return $json;
    }

    public static function makeNote(Kernel $kernel, string $title): string
    {
        $made = Responses::json($kernel->handle(Requests::json('/graphql/admin', [
            'query' => 'mutation($title: String!) { createBrainMemory(input: {kind: NOTE, title: $title,'
                . ' origin: "the owner said so"}) { memory { id } } }',
            'variables' => ['title' => $title],
        ])));
        Assert::assertIsArray($made);
        Assert::assertIsArray($made['data'] ?? null);
        $payload = $made['data']['createBrainMemory'] ?? null;
        Assert::assertIsArray($payload);
        Assert::assertIsArray($payload['memory'] ?? null);
        $id = $payload['memory']['id'] ?? null;
        Assert::assertIsString($id);

        return $id;
    }

    /**
     * @param array<string, mixed> $variables
     * @return array<mixed>
     */
    public static function graphql(Kernel $kernel, string $query, array $variables = []): array
    {
        $json = Responses::json($kernel->handle(Requests::json(
            '/graphql/admin',
            ['query' => $query, 'variables' => $variables],
        )));
        Assert::assertIsArray($json);

        return $json;
    }

    /** What is at this path under the answer's `data`. */
    public static function dataAt(mixed $answer, string ...$path): mixed
    {
        $value = is_array($answer) ? $answer['data'] ?? null : null;
        foreach ($path as $key) {
            $value = is_array($value) ? $value[$key] ?? null : null;
        }

        return $value;
    }
}
