<?php

declare(strict_types=1);

namespace App\Tests\Ports\Embedder;

use App\Application\EmbedText\Data\TextToEmbed;
use App\Application\EmbedText\EmbedText;
use App\Domain\Meaning\Embedding;
use App\Domain\Meaning\Vector;
use App\Domain\Memory\InvalidValue;
use App\Presentation\Embedder\Listener;
use App\Presentation\Embedder\Queue;
use App\Presentation\Embedder\Serve;
use App\Tests\Support\TestTextModel;
use App\Tests\TestContainer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;
use Turnout\Testing\StandIn;

use function Safe\fclose;
use function Safe\fwrite;
use function Safe\json_encode;
use function Safe\stream_get_contents;
use function Safe\stream_set_blocking;
use function Safe\stream_socket_client;

/**
 * The embedder's way in, over a real socket on this machine, with a stand-in for EmbedText: the
 * requests read, each text of a request sent to the use case, a question before a batch's next
 * text, the answers written, and what can't be read refused.
 */
final class ServeTest extends TestCase
{
    private Listener $listener;
    private Queue $queue;

    protected function setUp(): void
    {
        $this->listener = Listener::open('127.0.0.1:0');
        $this->queue = new Queue();
    }

    public function testEachTextOfARequestIsEmbeddedAndTheVectorsAnsweredTogether(): void
    {
        $embed = StandIn::giving(self::embedding([3, 4]));
        $serve = self::serve($embed);
        $client = $this->send(self::post(['role' => 'passage', 'texts' => ['Esti kerékpározás', 'Vízóra']]));

        self::assertSame(1, $serve->round($this->listener, $this->queue));
        self::assertNull(self::answer($client));
        self::assertSame(1, $serve->round($this->listener, $this->queue));

        self::assertSame(
            "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\nContent-Length: 54\r\nConnection: close\r\n\r\n"
            . '{"model":"test-model","vectors":[[0.6,0.8],[0.6,0.8]]}',
            self::answer($client),
        );
        self::assertEquals(new TextToEmbed('passage', 'Vízóra'), $embed->received());
        self::assertSame(0, $serve->round($this->listener, $this->queue));
    }

    public function testAQuestionIsAnsweredBeforeTheRestOfABatch(): void
    {
        $serve = self::serve(StandIn::giving(self::embedding([1, 0])));
        $batch = $this->send(self::post(['role' => 'passage', 'texts' => ['one', 'two', 'three']]));
        $serve->round($this->listener, $this->queue);
        $question = $this->send(self::post(['role' => 'question', 'texts' => ['bike ride']]));

        $serve->round($this->listener, $this->queue);

        self::assertStringEndsWith('{"model":"test-model","vectors":[[1,0]]}', (string) self::answer($question));
        self::assertNull(self::answer($batch));
        $serve->round($this->listener, $this->queue);
        $serve->round($this->listener, $this->queue);
        self::assertStringEndsWith(
            '{"model":"test-model","vectors":[[1,0],[1,0],[1,0]]}',
            (string) self::answer($batch),
        );
    }

    public function testHealthSaysTheModelAndHowManyWait(): void
    {
        $serve = self::serve(StandIn::giving(self::embedding([1, 0])));
        $this->send(self::post(['role' => 'passage', 'texts' => ['one', 'two']]));
        $serve->round($this->listener, $this->queue);
        $client = $this->send("GET /health HTTP/1.1\r\nHost: embedder\r\n\r\n");

        $serve->round($this->listener, $this->queue);

        $answer = (string) self::answer($client);
        self::assertStringStartsWith("HTTP/1.1 200 OK\r\n", $answer);
        self::assertStringEndsWith("\r\n\r\n{\"model\":\"test-model\",\"waiting\":1}", $answer);
    }

    public function testRequestsThatCameTogetherAreAllTaken(): void
    {
        $serve = self::serve(StandIn::giving(self::embedding([1, 0])));
        $one = $this->send("GET /health HTTP/1.1\r\n\r\n");
        $other = $this->send("GET /health HTTP/1.1\r\n\r\n");
        usleep(10_000);

        $serve->round($this->listener, $this->queue);

        self::assertNotNull(self::answer($one));
        self::assertNotNull(self::answer($other));
    }

    public function testBatchesAreWorkedOnOneAfterTheOther(): void
    {
        $serve = self::serve(StandIn::giving(self::embedding([1, 0])));
        $first = $this->send(self::post(['role' => 'passage', 'texts' => ['one']]));
        $second = $this->send(self::post(['role' => 'passage', 'texts' => ['two', 'three']]));
        usleep(10_000);

        self::assertSame(1, $serve->round($this->listener, $this->queue));
        self::assertNotNull(self::answer($first));
        self::assertSame(1, $serve->round($this->listener, $this->queue));
        self::assertSame(1, $serve->round($this->listener, $this->queue));
        self::assertStringEndsWith('"vectors":[[1,0],[1,0]]}', (string) self::answer($second));
        self::assertSame(0, $this->queue->count());
    }

    public function testAHundredTextsAreTakenInOneRequest(): void
    {
        $serve = self::serve(StandIn::giving(self::embedding([1, 0])));
        $this->send(self::post(['role' => 'passage', 'texts' => array_fill(0, 100, 'a')]));

        self::assertSame(1, $serve->round($this->listener, $this->queue));
        self::assertSame(1, $this->queue->count());
    }

    public function testItWaitsForRequestsOnlyWhenNothingWaitsToBeEmbedded(): void
    {
        $serve = self::serve(StandIn::giving(self::embedding([1, 0])));
        $idle = microtime(true);
        $serve->round($this->listener, $this->queue);
        self::assertGreaterThan(0.5, microtime(true) - $idle);

        $this->send(self::post(['role' => 'passage', 'texts' => ['one', 'two', 'three']]));
        $serve->round($this->listener, $this->queue);
        $busy = microtime(true);
        $serve->round($this->listener, $this->queue);
        $serve->round($this->listener, $this->queue);
        self::assertLessThan(0.5, microtime(true) - $busy);
    }

    public function testAConnectionThatSendsNothingYetHoldsNothingUp(): void
    {
        $serve = self::serve(StandIn::giving(self::embedding([1, 0])));
        $quiet = stream_socket_client('tcp://' . $this->listener->address(), timeout: 1);
        $client = $this->send(self::post(['role' => 'question', 'texts' => ['a']]));
        usleep(10_000);

        self::assertSame(1, $serve->round($this->listener, $this->queue));
        self::assertNotNull(self::answer($client));
        fwrite($quiet, "GET /health HTTP/1.1\r\n\r\n");
        stream_set_blocking($quiet, false);
        $serve->round($this->listener, $this->queue);
        self::assertNotNull(self::answer($quiet));
    }

    public function testAClosedConnectionIsLetGo(): void
    {
        $serve = self::serve(StandIn::giving(self::embedding([1, 0])));
        $gone = $this->send("POST /embed HTTP/1.1\r\nContent-Length: 10\r\n\r\n");
        $serve->round($this->listener, $this->queue);
        fclose($gone);
        $serve->round($this->listener, $this->queue);

        // nothing left to read: the next round waits for a request again
        $start = microtime(true);
        $serve->round($this->listener, $this->queue);
        self::assertGreaterThan(0.5, microtime(true) - $start);
    }

    public function testAHeadIsReadUpToItsLimit(): void
    {
        $serve = self::serve(StandIn::giving(self::embedding([1, 0])));
        $client = $this->send(str_pad('GET /health HTTP/1.1', Listener::MOST_HEAD, 'x'));
        for ($round = 0; $round < 3; $round++) {
            $serve->round($this->listener, $this->queue);
        }
        self::assertSame('', stream_get_contents($client));
        self::assertFalse(feof($client));

        fwrite($client, 'x');
        $serve->round($this->listener, $this->queue);

        self::assertStringStartsWith('HTTP/1.1 431 ', (string) self::answer($client));
    }

    public function testABodyAsLargeAsAllowedIsWaitedFor(): void
    {
        $serve = self::serve(StandIn::giving(self::embedding([1, 0])));
        $client = $this->send("POST /embed HTTP/1.1\r\nContent-Length: " . Listener::MOST_BODY . "\r\n\r\n{");

        $serve->round($this->listener, $this->queue);

        self::assertNull(self::answer($client));
    }

    /** @return iterable<string, array{string, non-empty-string}> */
    public static function lenient(): iterable
    {
        $body = '{"role":"question","texts":["a"]}';
        yield 'a header without a colon' => [
            "POST /embed HTTP/1.1\r\nX-Nothing\r\nContent-Length: " . strlen($body) . "\r\n\r\n{$body}",
            "HTTP/1.1 200 OK\r\n",
        ];
        yield 'a space before the colon' => [
            "POST /embed HTTP/1.1\r\nContent-Length : " . strlen($body) . "\r\n\r\n{$body}",
            "HTTP/1.1 200 OK\r\n",
        ];
        yield 'more than its length says' => [
            "POST /embed HTTP/1.1\r\nContent-Length: " . strlen($body) . "\r\n\r\n{$body}\r\nX-More: yes",
            "HTTP/1.1 200 OK\r\n",
        ];
        yield 'a header in the body' => [
            "POST /embed HTTP/1.1\r\nContent-Length: 30\r\n\r\nx\r\nTransfer-Encoding: chunked\r\n\r\nyy",
            "HTTP/1.1 400 Bad Request\r\n",
        ];
        yield 'a length that is no number' => [
            "POST /embed HTTP/1.1\r\nContent-Length: many\r\n\r\n",
            "HTTP/1.1 400 Bad Request\r\n",
        ];
    }

    /** @param non-empty-string $status */
    #[DataProvider('lenient')]
    public function testAHeadIsReadAsLooselyAsIsSafe(string $request, string $status): void
    {
        $serve = self::serve(StandIn::giving(self::embedding([1, 0])));
        $client = $this->send($request);

        $serve->round($this->listener, $this->queue);

        self::assertStringStartsWith($status, (string) self::answer($client));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function refused(): iterable
    {
        yield 'another path' => ["GET /embed HTTP/1.1\r\n\r\n", '404 Not Found', 'POST /embed or GET /health'];
        yield 'a body that is no JSON' => [self::raw('{'), '400 Bad Request', 'The body is not JSON: {\"role\": '
            . '\"question\" or \"passage\", \"texts\": [\"...\"]}'];
        yield 'no texts' => [self::post(['role' => 'question', 'texts' => []]), '400 Bad Request', 'Give the role '
            . '(\"question\" or \"passage\") and the texts, a list of 1 to 100'];
        yield 'no role' => [self::post(['texts' => ['a']]), '400 Bad Request', 'Give the role (\"question\" or '
            . '\"passage\") and the texts, a list of 1 to 100'];
        yield 'texts that are no list' => [self::post(['role' => 'question', 'texts' => ['a' => 'b']]),
            '400 Bad Request', 'Give the role (\"question\" or \"passage\") and the texts, a list of 1 to 100'];
        yield 'too many texts' => [self::post(['role' => 'passage', 'texts' => array_fill(0, 101, 'a')]),
            '400 Bad Request', 'At most 100 texts a request'];
        yield 'a text that is no string' => [self::post(['role' => 'passage', 'texts' => ['a', 7]]),
            '400 Bad Request', 'Every text is a string'];
        yield 'a body in chunks' => ["POST /embed HTTP/1.1\r\nTransfer-Encoding: chunked\r\n\r\n",
            '411 Length Required', 'Not a request it can read'];
        yield 'a body too large' => ["POST /embed HTTP/1.1\r\nContent-Length: 8388609\r\n\r\n",
            '413 Content Too Large', 'Not a request it can read'];
        yield 'a head too large' => ['GET /health HTTP/1.1' . str_repeat("\r\nX-A: b", 3000),
            '431 Request Header Fields Too Large', 'Not a request it can read'];
        yield 'no request line' => ["Hello\r\n\r\n", '400 Bad Request', 'Not a request it can read'];
        yield 'a length below zero' => ["POST /embed HTTP/1.1\r\nContent-Length: -1\r\n\r\n", '400 Bad Request',
            'Not a request it can read'];
    }

    #[DataProvider('refused')]
    public function testWhatCantBeReadIsRefused(string $request, string $status, string $error): void
    {
        $serve = self::serve(StandIn::giving(self::embedding([1, 0])));
        $client = $this->send($request);

        // a large request may take more than one read
        $answer = null;
        for ($round = 0; $answer === null && $round < 3; $round++) {
            self::assertSame(0, $serve->round($this->listener, $this->queue));
            $answer = self::answer($client);
        }

        $answer = (string) $answer;
        self::assertStringStartsWith("HTTP/1.1 {$status}\r\n", $answer);
        self::assertStringEndsWith('{"error":"' . $error . '"}', $answer);
        self::assertSame(0, $this->queue->count());
    }

    public function testARefusedTextAndABrokenModelAreSaid(): void
    {
        $refused = $this->send(self::post(['role' => 'recipe', 'texts' => ['a', 'b']]));
        $refusal = new InvalidValue('role', '"recipe" is not question or passage');
        self::assertSame(0, self::serve(StandIn::giving($refusal))->round($this->listener, $this->queue));
        $answer = (string) self::answer($refused);
        self::assertStringStartsWith("HTTP/1.1 400 Bad Request\r\n", $answer);
        self::assertStringEndsWith('{"error":"role \\"recipe\\" is not question or passage"}', $answer);

        $broken = $this->send(self::post(['role' => 'question', 'texts' => ['a']]));
        $broke = new BrokenPipe(new RuntimeException('The model could not run'), 'Embed');
        self::assertSame(0, self::serve(StandIn::giving($broke))->round($this->listener, $this->queue));
        $answer = (string) self::answer($broken);
        self::assertStringStartsWith("HTTP/1.1 500 Internal Server Error\r\n", $answer);
        self::assertStringEndsWith('{"error":"The model could not run"}', $answer);
        self::assertSame(0, $this->queue->count());
    }

    public function testARequestReadInPartsIsTakenOnceWhole(): void
    {
        $serve = self::serve(StandIn::giving(self::embedding([1, 0])));
        $body = json_encode(['role' => 'question', 'texts' => ['a']]);
        $head = 'POST /embed HTTP/1.1' . "\r\nContent-Length: " . strlen($body) . "\r\n\r\n";
        $client = $this->send($head . substr($body, 0, 5));
        self::assertSame(0, $serve->round($this->listener, $this->queue));

        fwrite($client, substr($body, 5));

        self::assertSame(1, $serve->round($this->listener, $this->queue));
        self::assertStringEndsWith('{"model":"test-model","vectors":[[1,0]]}', (string) self::answer($client));
    }

    public function testAClientThatLeftIsNotAnswered(): void
    {
        $serve = self::serve(StandIn::giving(self::embedding([1, 0])));
        $client = $this->send(self::post(['role' => 'question', 'texts' => ['a']]));
        $serve->round($this->listener, $this->queue);
        $gone = $this->send("POST /embed HTTP/1.1\r\nContent-Length: 10\r\n\r\n");
        fclose($gone);

        self::assertSame(0, $serve->round($this->listener, $this->queue));
        self::assertStringEndsWith('{"model":"test-model","vectors":[[1,0]]}', (string) self::answer($client));
    }

    private static function serve(StandIn $embed): Serve
    {
        return new Serve(
            TestContainer::create()->get(Pipelines::class)->with([EmbedText::class => $embed]),
            new TestTextModel(),
        );
    }

    /** @param list<float|int> $values */
    private static function embedding(array $values): Embedding
    {
        $vector = Vector::from($values);

        return $vector instanceof Vector
            ? new Embedding('test-model', $vector)
            : throw new RuntimeException('No vector');
    }

    /** @param array<string, mixed> $body */
    private static function post(array $body): string
    {
        return self::raw(json_encode($body));
    }

    private static function raw(string $body): string
    {
        return "POST /embed HTTP/1.1\r\nHost: embedder\r\nContent-Type: application/json\r\nContent-Length: "
            . strlen($body) . "\r\n\r\n{$body}";
    }

    /** @return resource */
    private function send(string $request)
    {
        $client = stream_socket_client('tcp://' . $this->listener->address(), timeout: 1);
        fwrite($client, $request);
        stream_set_blocking($client, false);

        return $client;
    }

    /**
     * The whole answer, once the embedder wrote it and closed the connection; null before.
     *
     * @param resource $client
     */
    private static function answer($client): ?string
    {
        usleep(10_000);
        $read = stream_get_contents($client);

        return feof($client) ? $read : null;
    }
}
