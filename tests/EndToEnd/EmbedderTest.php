<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Domain\Meaning\TextRole;
use App\Infrastructure\Embedder\E5Model;
use App\Infrastructure\Embedder\HttpEmbedder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\HttpClient;

use function Safe\fclose;
use function Safe\proc_close;
use function Safe\stream_get_contents;
use function Safe\stream_get_line;
use function Safe\stream_socket_get_name;
use function Safe\stream_socket_server;

/**
 * The embedder as its container runs it (`embedder:serve`, with the real model), asked as the app
 * and the worker ask it, and stopped by SIGTERM. Skipped without the model (see E5ModelTest).
 */
final class EmbedderTest extends TestCase
{
    public function testTheAppAsksTheEmbedderForVectors(): void
    {
        if (!is_file(__DIR__ . '/../../var/model/' . E5Model::MODEL_FILE)) {
            self::markTestSkipped('No model here: docker/embedder/fetch-model var/model puts it in var/model');
        }
        $address = self::freeAddress();
        // @phpstan-ignore theCodingMachineSafe.function (Safe's takes a command line only, not its words)
        $process = proc_open(
            ['php', __DIR__ . '/../../vendor/bin/turnout', 'embedder:serve', "--listen={$address}"],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        try {
            self::assertMatchesRegularExpression(
                '/^Listening on ' . preg_quote($address, '/') . ': ' . preg_quote(E5Model::VERSION, '/') . '$/',
                stream_get_line($pipes[1], 1000, "\n"),
            );
            $embedder = new HttpEmbedder(HttpClient::create(), "http://{$address}", 2.0, 60.0);

            $asked = $embedder->embed(TextRole::Question, ['bike ride']);
            $sent = $embedder->embed(TextRole::Passage, ['Esti kerékpározás', 'Vízóra']);

            self::assertSame(E5Model::VERSION, $asked[0]->model);
            self::assertCount(2, $sent);
            self::assertLessThan(
                $asked[0]->vector->distanceTo($sent[1]->vector),
                $asked[0]->vector->distanceTo($sent[0]->vector),
            );
        } finally {
            proc_terminate($process, SIGTERM);
            $output = stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $code = proc_close($process);
        }
        self::assertSame(143, $code);
        self::assertStringContainsString('Embedded 3 text(s).', $output);
    }

    private static function freeAddress(): string
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);

        return $address;
    }
}
