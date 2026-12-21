<?php

declare(strict_types=1);

namespace App\Tests\Ports\Cli;

use App\Domain\Meaning\TextModel;
use App\Tests\Support\TestTextModel;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Console\Console;
use Turnout\Testing\CommandLines;

use function Safe\fwrite;
use function Safe\getmypid;
use function Safe\pcntl_signal;
use function Safe\posix_kill;
use function Safe\stream_socket_client;
use function Safe\stream_socket_get_name;
use function Safe\stream_socket_server;

/**
 * `embedder:serve`, as the embedder container runs it, on the stand-in model: the model loaded
 * (a text embedded first), a line once it listens, the texts sent embedded, and SIGTERM (a deploy)
 * stopping it, its port let go, with how many texts it embedded.
 */
final class EmbedderServeCommandTest extends TestCase
{
    public function testItServesUntilAskedToStop(): void
    {
        $kernel = TestContainer::kernel();
        $address = self::freeAddress();
        $client = null;
        pcntl_async_signals(true);
        // a second after it started, two texts are sent; a second later it is stopped as a deploy
        // stops it: SIGTERM
        pcntl_signal(SIGALRM, static function () use ($address, &$client): void {
            if ($client === null) {
                $client = stream_socket_client("tcp://{$address}", timeout: 1);
                $body = '{"role":"passage","texts":["Esti kerékpározás","Vízóra"]}';
                fwrite($client, "POST /embed HTTP/1.1\r\nContent-Length: " . strlen($body) . "\r\n\r\n{$body}");
                pcntl_alarm(1);

                return;
            }
            posix_kill(getmypid(), SIGTERM);
        });
        pcntl_alarm(1);

        $ran = CommandLines::run(Console::standalone($kernel, 'brain', 'test'), [
            'embedder:serve',
            "--listen={$address}",
        ]);
        pcntl_signal(SIGALRM, SIG_DFL);

        self::assertSame(143, $ran->code, $ran->errors);
        self::assertStringStartsWith("Listening on {$address}: test-model\n", $ran->output);
        self::assertStringContainsString('Embedded 2 text(s).', $ran->output);
        $model = $kernel->container()->get(TextModel::class);
        self::assertInstanceOf(TestTextModel::class, $model);
        self::assertSame(['warm up', 'Esti kerékpározás', 'Vízóra'], $model->texts);
        // its port is free again
        self::assertSame($address, stream_socket_get_name(stream_socket_server("tcp://{$address}"), false));
    }

    private static function freeAddress(): string
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');

        return stream_socket_get_name($socket, false);
    }
}
