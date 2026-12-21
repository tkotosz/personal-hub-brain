<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Embedder;

use App\Domain\Meaning\EmbedderDown;
use App\Domain\Meaning\TextRole;
use App\Infrastructure\Embedder\HttpEmbedder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_decode;

final class HttpEmbedderTest extends TestCase
{
    /** @var list<array{string, string, array<mixed>}> method, URL, options */
    private array $requests = [];

    public function testTheTextsAreSentWithTheirRoleAndTheVectorsComeBackInOrder(): void
    {
        $embeddings = $this->embedder([new MockResponse('{"model": "e5", "vectors": [[3, 4], [0, 2.5]]}')])
            ->embed(TextRole::Passage, ['Esti kerékpározás', 'Vízóra']);

        self::assertSame(['POST', 'http://embedder.test:8090/embed'], array_slice($this->requests[0], 0, 2));
        $sent = $this->requests[0][2]['body'] ?? null;
        self::assertSame(
            ['role' => 'passage', 'texts' => ['Esti kerékpározás', 'Vízóra']],
            json_decode(is_string($sent) ? $sent : '', true),
        );
        self::assertSame(300.0, $this->requests[0][2]['timeout'] ?? null);
        self::assertSame(300.0, $this->requests[0][2]['max_duration'] ?? null);
        self::assertCount(2, $embeddings);
        self::assertSame('e5', $embeddings[0]->model);
        self::assertSame([0.6, 0.8], $embeddings[0]->vector->values);
        self::assertSame([0.0, 1.0], $embeddings[1]->vector->values);
    }

    public function testAQuestionHasTheShortTimeLimit(): void
    {
        $this->embedder([new MockResponse('{"model": "e5", "vectors": [[1, 0]]}')])
            ->embed(TextRole::Question, ['bike ride']);

        self::assertSame(2.0, $this->requests[0][2]['timeout'] ?? null);
        self::assertSame(2.0, $this->requests[0][2]['max_duration'] ?? null);
        $sent = $this->requests[0][2]['body'] ?? null;
        self::assertSame(
            ['role' => 'question', 'texts' => ['bike ride']],
            json_decode(is_string($sent) ? $sent : '', true),
        );
    }

    /** @return iterable<string, array{MockResponse, string}> */
    public static function failures(): iterable
    {
        yield 'no answer' => [
            new MockResponse([new TransportException('Could not resolve host: embedder')]),
            'The embedder did not answer: Could not resolve host: embedder',
        ];
        yield 'an error' => [new MockResponse('{"error": "x"}', ['http_code' => 500]), 'The embedder did not answer: '];
        yield 'no model' => [new MockResponse('{"vectors": [[1]]}'), 'without a model and a vector for each text'];
        yield 'an empty model' => [new MockResponse('{"model": "", "vectors": [[1]]}'), 'without a model'];
        yield 'no vectors' => [new MockResponse('{"model": "e5"}'), 'without a model and a vector for each text'];
        yield 'fewer vectors' => [new MockResponse('{"model": "e5", "vectors": []}'), 'a vector for each text'];
        yield 'a vector of words' => [
            new MockResponse('{"model": "e5", "vectors": [[1, "two"]]}'),
            'The embedder gave a vector that is none: vector has no numbers',
        ];
        yield 'a vector that is none' => [
            new MockResponse('{"model": "e5", "vectors": [7]}'),
            'The embedder gave a vector that is none: vector has no numbers',
        ];
        yield 'zeros' => [
            new MockResponse('{"model": "e5", "vectors": [[0, 0]]}'),
            'The embedder gave a vector that is none: vector is all zeros: it points nowhere',
        ];
    }

    #[DataProvider('failures')]
    public function testAnAnswerThatIsNoneIsTheEmbedderDown(MockResponse $response, string $why): void
    {
        $this->expectException(EmbedderDown::class);
        $this->expectExceptionMessageIsOrContains($why);

        $this->embedder([$response])->embed(TextRole::Question, ['bike ride']);
    }

    /** @param list<MockResponse> $responses */
    private function embedder(array $responses): HttpEmbedder
    {
        $answers = $responses;
        $client = new MockHttpClient(
            function (string $method, string $url, array $options) use (&$answers): MockResponse {
                $this->requests[] = [$method, $url, $options];

                return array_shift($answers) ?? new MockResponse('', ['http_code' => 500]);
            },
        );

        return new HttpEmbedder($client, 'http://embedder.test:8090/', 2.0, 300.0);
    }
}
