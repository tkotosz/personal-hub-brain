<?php

declare(strict_types=1);

namespace App\Presentation\Embedder;

use function Safe\json_encode;
use function Safe\stream_set_blocking;
use function Safe\stream_socket_get_name;
use function Safe\stream_socket_server;

/**
 * The embedder's own small HTTP/1.1 server, on the brain's network only: connections accepted
 * and read without waiting, so the embedder can look for a question between two texts; a request
 * read whole is given once (its method, path and body, by Content-Length); each answer is JSON,
 * written whole, and closes its connection. Nothing more of HTTP: no keep-alive, no chunked
 * bodies (refused with 411). Its socket and connections close when it goes (PHP closes a stream
 * with the last reference to it).
 */
final class Listener
{
    /** The most a request's head and body may hold. */
    public const int MOST_HEAD = 16_384;
    public const int MOST_BODY = 8_388_608;

    /** @var array<int, resource> the connections open, by number */
    private array $connections = [];

    /** @var array<int, string> what each connection sent so far */
    private array $read = [];

    private int $counted = 0;

    /** @param resource $server */
    private function __construct(private $server)
    {
    }

    /** Listening on `host:port` (port 0: one the system chooses, `address()` says which). */
    public static function open(string $address): self
    {
        return new self(stream_socket_server("tcp://{$address}"));
    }

    /** The address it listens on, its port as bound. */
    public function address(): string
    {
        return stream_socket_get_name($this->server, false);
    }

    /**
     * The requests read whole within `$wait` seconds (0: only what is there now).
     *
     * @return list<Received>
     */
    public function receive(float $wait): array
    {
        $readable = [$this->server, ...$this->connections];
        $none = [];
        // false is an answer: a signal (SIGTERM) came while waiting; the streams are then read
        // without waiting, and give nothing
        @stream_select($readable, $none, $none, 0, (int) ($wait * 1_000_000));
        $received = [];
        foreach ($readable as $stream) {
            $connections = $stream === $this->server
                ? $this->accept()
                : [array_search($stream, $this->connections, true)];
            foreach ($connections as $connection) {
                $request = $connection === false ? null : $this->read($connection);
                if ($request !== null) {
                    $received[] = $request;
                }
            }
        }

        return $received;
    }

    /**
     * The answer written, its connection closed; nothing when the other end left.
     *
     * @param array<string, mixed> $body
     */
    public function answer(int $connection, int $status, array $body): void
    {
        $stream = $this->connections[$connection] ?? null;
        if ($stream === null) {
            return;
        }
        $json = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $reason = match ($status) {
            200 => 'OK',
            400 => 'Bad Request',
            404 => 'Not Found',
            411 => 'Length Required',
            413 => 'Content Too Large',
            431 => 'Request Header Fields Too Large',
            default => 'Internal Server Error',
        };
        $message = "HTTP/1.1 {$status} {$reason}\r\nContent-Type: application/json\r\nContent-Length: "
            . strlen($json) . "\r\nConnection: close\r\n\r\n{$json}";
        // written whole: a blocking write goes on until all of it is sent, or the other end left
        stream_set_blocking($stream, true);
        // @phpstan-ignore theCodingMachineSafe.function (false is an answer: the other end left)
        @fwrite($stream, $message);
        $this->drop($connection);
    }

    /**
     * The new connections taken, their numbers given (what each sent is read at once: it is often
     * there already).
     *
     * @return list<int>
     */
    private function accept(): array
    {
        $taken = [];
        // @phpstan-ignore theCodingMachineSafe.function (false is an answer: no other connection waits)
        while (($stream = @stream_socket_accept($this->server, 0)) !== false) {
            stream_set_blocking($stream, false);
            $this->connections[++$this->counted] = $stream;
            $this->read[$this->counted] = '';
            $taken[] = $this->counted;
        }

        return $taken;
    }

    private function read(int $connection): ?Received
    {
        // @phpstan-ignore theCodingMachineSafe.function (false is an answer: the connection broke)
        $bytes = @fread($this->connections[$connection], 65_536);
        if ($bytes === false || ($bytes === '' && feof($this->connections[$connection]))) {
            $this->drop($connection);

            return null;
        }
        $this->read[$connection] .= $bytes;

        return $this->whole($connection, $this->read[$connection]);
    }

    /** The request, once its head and body are all there; a refusal when it can't be one. */
    private function whole(int $connection, string $read): ?Received
    {
        $end = strpos($read, "\r\n\r\n");
        if ($end === false) {
            return strlen($read) > self::MOST_HEAD ? new Received($connection, '', '', '', 431) : null;
        }
        $lines = explode("\r\n", substr($read, 0, $end));
        $start = explode(' ', array_shift($lines));
        $length = 0;
        foreach ($lines as $line) {
            [$name, $value] = array_pad(explode(':', $line, 2), 2, '');
            $name = strtolower(trim($name));
            if ($name === 'transfer-encoding') {
                return new Received($connection, '', '', '', 411);
            }
            if ($name === 'content-length') {
                $length = (int) $value;
            }
        }
        if (count($start) !== 3 || $length < 0) {
            return new Received($connection, '', '', '', 400);
        }
        if ($length > self::MOST_BODY) {
            return new Received($connection, '', '', '', 413);
        }
        $body = substr($read, $end + 4);
        if (strlen($body) < $length) {
            return null;
        }
        $this->read[$connection] = '';

        return new Received($connection, $start[0], $start[1], substr($body, 0, $length));
    }

    /** The connection forgotten: PHP closes a stream with the last reference to it. */
    private function drop(int $connection): void
    {
        unset($this->connections[$connection], $this->read[$connection]);
    }
}
